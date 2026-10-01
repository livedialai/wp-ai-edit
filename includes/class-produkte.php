<?php
/**
 * Shop-Artikel: WooCommerce-Produkte lesen, anlegen und ändern.
 *
 * Deckt den Produktkatalog ab, den die Seiten-Fähigkeiten nicht erreichen:
 * Artikel anlegen, Preise (auch einzelne Größen-Varianten) ändern, Beschreibung,
 * Kategorien, Bilder, Bestand. Jede Änderung läuft über die Vorschlags-Schicht
 * und legt vorher eine Sicherung des alten Stands an.
 *
 * @package WP_AI_Edit
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Fähigkeiten für WooCommerce-Produkte.
 */
class WP_AI_Edit_Produkte {

	/**
	 * Ist WooCommerce aktiv und benutzbar?
	 *
	 * @return bool
	 */
	public static function verfuegbar(): bool {
		return class_exists( 'WooCommerce' ) && function_exists( 'wc_get_product' );
	}

	/**
	 * Alle Fähigkeiten dieser Gruppe registrieren.
	 *
	 * Wird nur aufgerufen, wenn WooCommerce läuft – sonst wären die Werkzeuge
	 * im Chat sichtbar, aber nicht ausführbar.
	 *
	 * @return void
	 */
	public static function registrieren(): void {
		if ( ! self::verfuegbar() ) {
			return;
		}
		self::produkte_auflisten();
		self::produkt_holen();
		self::produkt_setzen();
		self::preis_setzen();
	}

	/* ------------------------------------------------------------------ */
	/* Fähigkeiten                                                         */
	/* ------------------------------------------------------------------ */

	/**
	 * Fähigkeit: Produkte auflisten.
	 *
	 * @return void
	 */
	protected static function produkte_auflisten(): void {
		wp_register_ability(
			'kiedit/list-products',
			array(
				'label'               => __( 'Artikel auflisten', 'wp-ai-edit' ),
				'description'         => __( 'Listet Shop-Artikel (WooCommerce-Produkte) mit ID, Typ, Preis, Kategorien und Bestand. Mit "suche" nach Namen filtern, mit "status" eingrenzen (publish, draft, private). Bei variablen Artikeln stehen die Größen samt Varianten-IDs in der Antwort – diese IDs braucht set-price.', 'wp-ai-edit' ),
				'category'            => 'kiedit',
				'input_schema'        => array(
					'type'                 => 'object',
					'properties'           => array(
						'suche'     => array( 'type' => 'string', 'description' => __( 'Namensbestandteil, z. B. "Margherita".', 'wp-ai-edit' ) ),
						'kategorie' => array( 'type' => 'string', 'description' => __( 'Kategorie-Name oder Kürzel.', 'wp-ai-edit' ) ),
						'status'    => array( 'type' => 'string', 'description' => __( 'publish, draft oder private.', 'wp-ai-edit' ) ),
						'pro_seite' => array( 'type' => 'integer', 'description' => __( 'Treffer pro Seite (1–50, Standard 20).', 'wp-ai-edit' ) ),
						'seite'     => array( 'type' => 'integer', 'description' => __( 'Seitennummer, Standard 1.', 'wp-ai-edit' ) ),
					),
					'additionalProperties' => false,
				),
				'execute_callback'    => array( __CLASS__, 'cb_produkte_auflisten' ),
				'permission_callback' => array( 'WP_AI_Edit_Abilities', 'darf_lesen' ),
				'meta'                => array( 'readonly' => true, 'show_in_rest' => true ),
			)
		);
	}

	/**
	 * Fähigkeit: einen Artikel vollständig auslesen.
	 *
	 * @return void
	 */
	protected static function produkt_holen(): void {
		wp_register_ability(
			'kiedit/get-product',
			array(
				'label'               => __( 'Artikel auslesen', 'wp-ai-edit' ),
				'description'         => __( 'Liefert alle Daten eines Artikels: Beschreibung, Preise, Kategorien, Bilder, Attribute und – bei variablen Artikeln – jede Größe mit eigener Varianten-ID, Preis und Bestand. Vor jeder Änderung aufrufen, um die Varianten-IDs zu kennen.', 'wp-ai-edit' ),
				'category'            => 'kiedit',
				'input_schema'        => array(
					'type'                 => 'object',
					'properties'           => array(
						'id' => array( 'type' => 'integer', 'description' => __( 'Produkt-ID.', 'wp-ai-edit' ) ),
					),
					'required'             => array( 'id' ),
					'additionalProperties' => false,
				),
				'execute_callback'    => array( __CLASS__, 'cb_produkt_holen' ),
				'permission_callback' => array( 'WP_AI_Edit_Abilities', 'darf_lesen' ),
				'meta'                => array( 'readonly' => true, 'show_in_rest' => true ),
			)
		);
	}

	/**
	 * Fähigkeit: Artikel anlegen oder ändern.
	 *
	 * @return void
	 */
	protected static function produkt_setzen(): void {
		wp_register_ability(
			'kiedit/set-product',
			array(
				'label'               => __( 'Artikel anlegen oder ändern', 'wp-ai-edit' ),
				'description'         => __( 'Legt einen Shop-Artikel an (ohne id) oder ändert ihn (mit id): Name, Beschreibung, Kurzbeschreibung, Status, Kategorien, Preis, Angebotspreis, SKU, Bestand, Gewicht, Produktbild. Mit "groessen" werden Größen-Varianten gepflegt (z. B. 28cm/32cm/40cm) – jede Größe mit eigenem Preis und Bestand. Ohne "direkt" wird nur vorgeschlagen.', 'wp-ai-edit' ),
				'category'            => 'kiedit',
				'input_schema'        => array(
					'type'                 => 'object',
					'properties'           => array(
						'id'             => array( 'type' => 'integer', 'description' => __( 'Produkt-ID. Weglassen oder 0 = neuer Artikel.', 'wp-ai-edit' ) ),
						'name'           => array( 'type' => 'string', 'description' => __( 'Artikelname.', 'wp-ai-edit' ) ),
						'beschreibung'   => array( 'type' => 'string', 'description' => __( 'Beschreibung (HTML erlaubt).', 'wp-ai-edit' ) ),
						'kurzbeschreibung' => array( 'type' => 'string', 'description' => __( 'Kurzbeschreibung.', 'wp-ai-edit' ) ),
						'status'         => array( 'type' => 'string', 'description' => __( 'publish (im Shop sichtbar), draft (nur intern) oder private.', 'wp-ai-edit' ) ),
						'kategorien'     => array(
							'type'        => 'array',
							'items'       => array( 'type' => 'string' ),
							'description' => __( 'Kategorie-Namen; fehlende werden angelegt.', 'wp-ai-edit' ),
						),
						'preis'          => array( 'type' => 'string', 'description' => __( 'Regulärer Preis, z. B. "12.00".', 'wp-ai-edit' ) ),
						'angebotspreis'  => array( 'type' => 'string', 'description' => __( 'Reduzierter Preis, leer entfernt ihn.', 'wp-ai-edit' ) ),
						'sku'            => array( 'type' => 'string', 'description' => __( 'Artikelnummer.', 'wp-ai-edit' ) ),
						'lagerbestand'   => array( 'type' => 'integer', 'description' => __( 'Bestand; -1 = Bestandsführung aus.', 'wp-ai-edit' ) ),
						'bild_id'        => array( 'type' => 'integer', 'description' => __( 'Medien-ID des Produktbilds (aus generate-image).', 'wp-ai-edit' ) ),
						'gewicht'        => array( 'type' => 'string', 'description' => __( 'Gewicht.', 'wp-ai-edit' ) ),
						'groessen'       => array(
							'type'        => 'array',
							'description' => __( 'Größen-Varianten, z. B. Bezeichnung "32cm" mit eigenem Preis.', 'wp-ai-edit' ),
							'items'       => array(
								'type'       => 'object',
								'properties' => array(
									'bezeichnung'   => array( 'type' => 'string', 'description' => __( 'Größe, z. B. "32cm".', 'wp-ai-edit' ) ),
									'preis'         => array( 'type' => 'string', 'description' => __( 'Preis dieser Größe.', 'wp-ai-edit' ) ),
									'angebotspreis' => array( 'type' => 'string', 'description' => __( 'Reduzierter Preis dieser Größe.', 'wp-ai-edit' ) ),
									'lagerbestand'  => array( 'type' => 'integer', 'description' => __( 'Bestand dieser Größe.', 'wp-ai-edit' ) ),
								),
								'required'   => array( 'bezeichnung' ),
							),
						),
						'direkt'         => array( 'type' => 'boolean', 'description' => __( 'true = sofort anwenden statt vorschlagen.', 'wp-ai-edit' ) ),
					),
					'additionalProperties' => false,
				),
				'execute_callback'    => array( __CLASS__, 'cb_produkt_setzen' ),
				'permission_callback' => array( 'WP_AI_Edit_Abilities', 'darf_schreiben' ),
				'meta'                => array( 'destructive' => true, 'show_in_rest' => true ),
			)
		);
	}

	/**
	 * Fähigkeit: einzelnen Preis ändern.
	 *
	 * @return void
	 */
	protected static function preis_setzen(): void {
		wp_register_ability(
			'kiedit/set-price',
			array(
				'label'               => __( 'Preis ändern', 'wp-ai-edit' ),
				'description'         => __( 'Ändert den Preis eines Artikels. Bei variablen Artikeln (mehrere Größen) unbedingt variante_id mitgeben; die IDs liefert list-products oder get-product. Ohne "direkt" wird nur vorgeschlagen, der alte Preis wird gesichert.', 'wp-ai-edit' ),
				'category'            => 'kiedit',
				'input_schema'        => array(
					'type'                 => 'object',
					'properties'           => array(
						'id'            => array( 'type' => 'integer', 'description' => __( 'Produkt-ID.', 'wp-ai-edit' ) ),
						'variante_id'   => array( 'type' => 'integer', 'description' => __( 'Varianten-ID der Größe (bei variablen Artikeln).', 'wp-ai-edit' ) ),
						'preis'         => array( 'type' => 'string', 'description' => __( 'Neuer regulärer Preis, z. B. "12.00".', 'wp-ai-edit' ) ),
						'angebotspreis' => array( 'type' => 'string', 'description' => __( 'Optional: neuer Angebotspreis; leer entfernt ihn.', 'wp-ai-edit' ) ),
						'direkt'        => array( 'type' => 'boolean', 'description' => __( 'true = sofort anwenden statt vorschlagen.', 'wp-ai-edit' ) ),
					),
					'required'             => array( 'id', 'preis' ),
					'additionalProperties' => false,
				),
				'execute_callback'    => array( __CLASS__, 'cb_preis_setzen' ),
				'permission_callback' => array( 'WP_AI_Edit_Abilities', 'darf_schreiben' ),
				'meta'                => array( 'destructive' => true, 'show_in_rest' => true ),
			)
		);
	}

	/* ------------------------------------------------------------------ */
	/* Callbacks                                                           */
	/* ------------------------------------------------------------------ */

	/**
	 * Callback: Artikel auflisten.
	 *
	 * @param array $input Eingabe.
	 * @return array|WP_Error
	 */
	public static function cb_produkte_auflisten( $input = array() ) {
		if ( ! self::verfuegbar() ) {
			return new WP_Error( 'kiedit_woo', __( 'WooCommerce ist nicht aktiv.', 'wp-ai-edit' ) );
		}

		$pro_seite = (int) ( $input['pro_seite'] ?? 20 );
		$pro_seite = max( 1, min( 50, $pro_seite ) );
		$seite     = max( 1, (int) ( $input['seite'] ?? 1 ) );

		$args = array(
			'limit'    => $pro_seite,
			'page'     => $seite,
			'orderby'  => 'title',
			'order'    => 'ASC',
			'paginate' => false,
		);

		if ( ! empty( $input['suche'] ) ) {
			$args['search'] = '*' . sanitize_text_field( (string) $input['suche'] ) . '*';
		}
		if ( ! empty( $input['status'] ) ) {
			$args['status'] = sanitize_key( (string) $input['status'] );
		}
		if ( ! empty( $input['kategorie'] ) ) {
			$kategorie = sanitize_text_field( (string) $input['kategorie'] );
			$term      = get_term_by( 'slug', $kategorie, 'product_cat' );
			if ( ! $term ) {
				$term = get_term_by( 'name', $kategorie, 'product_cat' );
			}
			$args['category'] = array( $term ? $term->slug : $kategorie );
		}

		$produkte = wc_get_products( $args );
		$liste    = array();

		foreach ( $produkte as $p ) {
			$eintrag = array(
				'id'         => $p->get_id(),
				'name'       => $p->get_name(),
				'typ'        => $p->get_type(),
				'status'     => $p->get_status(),
				'preis'      => $p->get_price(),
				'kategorien' => self::kategorien_namen( $p ),
				'lager'      => $p->get_stock_status(),
			);

			if ( $p->is_type( 'variable' ) ) {
				$eintrag['preisspanne'] = array( 'von' => $p->get_variation_price( 'min' ), 'bis' => $p->get_variation_price( 'max' ) );
				$eintrag['varianten']   = self::varianten_kurz( $p );
			}

			$liste[] = $eintrag;
		}

		return array(
			'seite'    => $seite,
			'pro_seite' => $pro_seite,
			'anzahl'   => count( $liste ),
			'artikel'  => $liste,
		);
	}

	/**
	 * Callback: Artikel auslesen.
	 *
	 * @param array $input Eingabe.
	 * @return array|WP_Error
	 */
	public static function cb_produkt_holen( $input = array() ) {
		$p = self::produkt( (int) ( $input['id'] ?? 0 ) );
		if ( is_wp_error( $p ) ) {
			return $p;
		}

		$daten = array(
			'id'                => $p->get_id(),
			'name'              => $p->get_name(),
			'typ'               => $p->get_type(),
			'status'            => $p->get_status(),
			'beschreibung'      => $p->get_description(),
			'kurzbeschreibung'  => $p->get_short_description(),
			'preis'             => $p->get_regular_price(),
			'angebotspreis'     => $p->get_sale_price(),
			'sku'               => $p->get_sku(),
			'kategorien'        => self::kategorien_namen( $p ),
			'bild_id'           => $p->get_image_id(),
			'lager'             => $p->get_stock_status(),
			'lagerbestand'      => $p->get_stock_quantity(),
			'link'              => get_permalink( $p->get_id() ),
			'attribut_groesse'  => self::groessen_bezeichnungen( $p ),
		);

		if ( $p->is_type( 'variable' ) ) {
			$daten['varianten'] = self::varianten_lang( $p );
		}

		return $daten;
	}

	/**
	 * Callback: Artikel anlegen oder ändern.
	 *
	 * @param array $input Eingabe.
	 * @return array|WP_Error
	 */
	public static function cb_produkt_setzen( $input = array() ) {
		if ( ! self::verfuegbar() ) {
			return new WP_Error( 'kiedit_woo', __( 'WooCommerce ist nicht aktiv.', 'wp-ai-edit' ) );
		}

		$id = (int) ( $input['id'] ?? 0 );

		// Vorschlags-Modus: nur vorlegen.
		if ( ! WP_AI_Edit_Workflow::direkt_erlaubt( $input ) ) {
			$alt  = $id ? self::stand_json( $id ) : array();
			$text = $id
				? sprintf(
					/* translators: %s: Artikelname */
					__( 'Artikel ändern: %s', 'wp-ai-edit' ),
					(string) ( $input['name'] ?? ( '#' . $id ) )
				)
				: sprintf(
					/* translators: %s: Artikelname */
					__( 'Artikel anlegen: %s', 'wp-ai-edit' ),
					(string) ( $input['name'] ?? __( 'ohne Namen', 'wp-ai-edit' ) )
				);

			$v = WP_AI_Edit_Workflow::einreihen( 'set-product', array( 'id' => $id ), $input, $alt, $text );

			return array(
				'vorgeschlagen'    => true,
				'vorschlag_id'     => $v['id'],
				'nicht_angewendet' => true,
				'beschreibung'     => $text,
				'hinweis'          => __( 'Der Artikel ist NICHT geändert. Der Nutzer muss bestätigen.', 'wp-ai-edit' ),
			);
		}

		$ergebnis = self::schreiben( $input );

		if ( is_wp_error( $ergebnis ) ) {
			return $ergebnis;
		}

		self::protokoll( 'kiedit/set-product', $input, $ergebnis );

		return $ergebnis;
	}

	/**
	 * Callback: Preis ändern.
	 *
	 * @param array $input Eingabe.
	 * @return array|WP_Error
	 */
	public static function cb_preis_setzen( $input = array() ) {
		if ( ! self::verfuegbar() ) {
			return new WP_Error( 'kiedit_woo', __( 'WooCommerce ist nicht aktiv.', 'wp-ai-edit' ) );
		}

		$id      = (int) ( $input['id'] ?? 0 );
		$v_id    = (int) ( $input['variante_id'] ?? 0 );
		$produkt = self::produkt( $id );
		if ( is_wp_error( $produkt ) ) {
			return $produkt;
		}

		// Variable Artikel: Größe muss benannt werden – sonst wird geraten.
		if ( $produkt->is_type( 'variable' ) && ! $v_id ) {
			return new WP_Error(
				'kiedit_groesse',
				sprintf(
					/* translators: %s: Liste der Größen mit Varianten-IDs */
					__( 'Dieser Artikel hat Größen. Bitte variante_id mitgeben. Vorhanden: %s', 'wp-ai-edit' ),
					self::varianten_text( $produkt )
				)
			);
		}

		$preis = self::preis_wert( (string) ( $input['preis'] ?? '' ) );
		if ( '' === $preis ) {
			return new WP_Error( 'kiedit_preis', __( 'Kein gültiger Preis angegeben.', 'wp-ai-edit' ) );
		}
		$angebot = isset( $input['angebotspreis'] ) ? self::preis_wert( (string) $input['angebotspreis'] ) : null;

		$ziel      = $v_id ? wc_get_product( $v_id ) : $produkt;
		$ziel_name = $ziel ? $ziel->get_name() : ( '#' . $id );

		if ( ! WP_AI_Edit_Workflow::direkt_erlaubt( $input ) ) {
			$alt   = self::preis_stand( $produkt, $v_id );
			$text  = sprintf(
				/* translators: 1: Artikelname, 2: neuer Preis */
				__( 'Preis ändern: %1$s auf %2$s', 'wp-ai-edit' ),
				$ziel_name,
				$preis
			);
			$neu                = $input;
			$neu['_alt_preis']  = $alt;
			$v                  = WP_AI_Edit_Workflow::einreihen( 'set-price', array( 'id' => $id, 'variante_id' => $v_id ), $neu, $alt, $text );

			return array(
				'vorgeschlagen'    => true,
				'vorschlag_id'     => $v['id'],
				'nicht_angewendet' => true,
				'beschreibung'     => $text,
				'hinweis'          => __( 'Der Preis ist NICHT geändert. Der Nutzer muss bestätigen.', 'wp-ai-edit' ),
			);
		}

		$ergebnis = self::preis_schreiben( $id, $v_id, $preis, $angebot );
		if ( is_wp_error( $ergebnis ) ) {
			return $ergebnis;
		}

		self::protokoll( 'kiedit/set-price', $input, $ergebnis );

		return $ergebnis;
	}

	/* ------------------------------------------------------------------ */
	/* Schreiben                                                           */
	/* ------------------------------------------------------------------ */

	/**
	 * Artikel anlegen oder ändern (ohne Rückfrage).
	 *
	 * @param array $input Eingabe.
	 * @return array|WP_Error
	 */
	public static function schreiben( array $input ) {
		$id = (int) ( $input['id'] ?? 0 );

		if ( $id ) {
			$produkt = self::produkt( $id );
			if ( is_wp_error( $produkt ) ) {
				return $produkt;
			}
			WP_AI_Edit_Abilities::sicherung_anlegen( 'produkt', $id, (string) wp_json_encode( self::stand( $produkt ) ), $produkt->get_name() );
		}

		$groessen = isset( $input['groessen'] ) && is_array( $input['groessen'] ) ? $input['groessen'] : array();
		$neu      = ( ! $id && ! empty( $groessen ) ) || ( $id && $groessen );

		if ( ! $id ) {
			$produkt = $neu ? new WC_Product_Variable() : new WC_Product_Simple();
		} elseif ( $neu && ! $produkt->is_type( 'variable' ) ) {
			// Aus einem einfachen Artikel mit Größen wird ein variabler.
			$produkt = new WC_Product_Variable( $id );
		}

		if ( isset( $input['name'] ) && '' !== trim( (string) $input['name'] ) ) {
			$produkt->set_name( wp_strip_all_tags( (string) $input['name'] ) );
		}
		if ( isset( $input['beschreibung'] ) ) {
			$produkt->set_description( wp_kses_post( (string) $input['beschreibung'] ) );
		}
		if ( isset( $input['kurzbeschreibung'] ) ) {
			$produkt->set_short_description( wp_kses_post( (string) $input['kurzbeschreibung'] ) );
		}
		if ( isset( $input['status'] ) ) {
			$status = sanitize_key( (string) $input['status'] );
			if ( in_array( $status, array( 'publish', 'draft', 'private', 'pending' ), true ) ) {
				$produkt->set_status( $status );
			}
		}
		if ( isset( $input['sku'] ) ) {
			$produkt->set_sku( wc_clean( (string) $input['sku'] ) );
		}
		if ( isset( $input['gewicht'] ) ) {
			$produkt->set_weight( wc_clean( (string) $input['gewicht'] ) );
		}
		if ( isset( $input['bild_id'] ) ) {
			$produkt->set_image_id( (int) $input['bild_id'] );
		}
		if ( ! empty( $input['kategorien'] ) && is_array( $input['kategorien'] ) ) {
			$produkt->set_category_ids( self::kategorien_ids( $input['kategorien'] ) );
		}

		// Preise nur beim einfachen Artikel direkt am Produkt setzen.
		if ( ! $groessen ) {
			if ( isset( $input['preis'] ) ) {
				$preis = self::preis_wert( (string) $input['preis'] );
				if ( '' === $preis ) {
					return new WP_Error( 'kiedit_preis', __( 'Kein gültiger Preis angegeben.', 'wp-ai-edit' ) );
				}
				$produkt->set_regular_price( $preis );
			}
			if ( array_key_exists( 'angebotspreis', $input ) ) {
				$angebot = self::preis_wert( (string) $input['angebotspreis'] );
				$produkt->set_sale_price( $angebot );
			}
		}

		if ( array_key_exists( 'lagerbestand', $input ) ) {
			$bestand = (int) $input['lagerbestand'];
			if ( $bestand < 0 ) {
				$produkt->set_manage_stock( false );
				$produkt->set_stock_status( 'instock' );
			} else {
				$produkt->set_manage_stock( true );
				$produkt->set_stock_quantity( $bestand );
				$produkt->set_stock_status( $bestand > 0 ? 'instock' : 'outofstock' );
			}
		}

		$produkt_id = $produkt->save();
		if ( ! $produkt_id ) {
			return new WP_Error( 'kiedit_speichern', __( 'Artikel konnte nicht gespeichert werden.', 'wp-ai-edit' ) );
		}

		$varianten = array();
		if ( $groessen ) {
			$varianten = self::groessen_schreiben( $produkt_id, $groessen );
			if ( is_wp_error( $varianten ) ) {
				return $varianten;
			}
			if ( function_exists( 'wc_delete_product_transients' ) ) {
				wc_delete_product_transients( $produkt_id );
			}
		}

		$fertig = wc_get_product( $produkt_id );

		return array(
			'id'         => $produkt_id,
			'name'       => $fertig ? $fertig->get_name() : '',
			'typ'        => $fertig ? $fertig->get_type() : '',
			'status'     => $fertig ? $fertig->get_status() : '',
			'link'       => get_permalink( $produkt_id ),
			'bearbeiten' => admin_url( 'post.php?post=' . $produkt_id . '&action=edit' ),
			'varianten'  => $varianten,
			'neu'        => ( 0 === $id ),
		);
	}

	/**
	 * Preis schreiben (ohne Rückfrage).
	 *
	 * @param int         $id       Produkt-ID.
	 * @param int         $v_id     Varianten-ID (0 = Produkt selbst).
	 * @param string      $preis    Neuer Preis.
	 * @param string|null $angebot  Neuer Angebotspreis (null = unberührt).
	 * @return array|WP_Error
	 */
	public static function preis_schreiben( int $id, int $v_id, string $preis, ?string $angebot = null ) {
		$produkt = self::produkt( $id );
		if ( is_wp_error( $produkt ) ) {
			return $produkt;
		}

		$ziel = $v_id ? wc_get_product( $v_id ) : $produkt;
		if ( ! $ziel ) {
			return new WP_Error( 'kiedit_variante', __( 'Variante nicht gefunden.', 'wp-ai-edit' ) );
		}
		if ( $v_id && (int) $ziel->get_parent_id() !== $id ) {
			return new WP_Error( 'kiedit_variante', __( 'Die Variante gehört nicht zu diesem Artikel.', 'wp-ai-edit' ) );
		}

		$alt = self::preis_stand( $produkt, $v_id );
		WP_AI_Edit_Abilities::sicherung_anlegen(
			'produkt-preis',
			$id,
			(string) wp_json_encode( array( 'variante_id' => $v_id, 'preise' => $alt ) ),
			$ziel->get_name()
		);

		$ziel->set_regular_price( $preis );
		if ( null !== $angebot ) {
			$ziel->set_sale_price( $angebot );
		}
		$ziel->save();

		if ( 0 === $v_id && $produkt->is_type( 'variable' ) ) {
			WC_Product_Variable::sync( $id );
		}
		if ( function_exists( 'wc_delete_product_transients' ) ) {
			wc_delete_product_transients( $id );
		}

		$nachher = wc_get_product( $v_id ? $v_id : $id );

		return array(
			'id'          => $id,
			'variante_id' => $v_id,
			'name'        => $nachher ? $nachher->get_name() : '',
			'preis_vorher' => $alt['regular_price'] ?? '',
			'preis'       => $nachher ? $nachher->get_regular_price() : $preis,
			'angebotspreis' => $nachher ? $nachher->get_sale_price() : $angebot,
			'link'        => get_permalink( $id ),
		);
	}

	/* ------------------------------------------------------------------ */
	/* Hilfen                                                              */
	/* ------------------------------------------------------------------ */

	/**
	 * Produkt holen oder Fehler zurückgeben.
	 *
	 * @param int $id Produkt-ID.
	 * @return WC_Product|WP_Error
	 */
	protected static function produkt( int $id ) {
		if ( $id <= 0 ) {
			return new WP_Error( 'kiedit_id', __( 'Produkt-ID fehlt.', 'wp-ai-edit' ) );
		}
		$p = wc_get_product( $id );
		if ( ! $p ) {
			return new WP_Error( 'kiedit_produkt', __( 'Artikel nicht gefunden.', 'wp-ai-edit' ) );
		}
		return $p;
	}

	/**
	 * Kompletten Stand eines Produkts als Array (für Sicherung und Rücknahme).
	 *
	 * @param WC_Product $p Produkt.
	 * @return array
	 */
	public static function stand( $p ): array {
		$daten = array(
			'id'               => $p->get_id(),
			'name'             => $p->get_name(),
			'typ'              => $p->get_type(),
			'status'           => $p->get_status(),
			'beschreibung'     => $p->get_description(),
			'kurzbeschreibung' => $p->get_short_description(),
			'preis'            => $p->get_regular_price(),
			'angebotspreis'    => $p->get_sale_price(),
			'sku'              => $p->get_sku(),
			'kategorien'       => self::kategorien_namen( $p ),
			'bild_id'          => $p->get_image_id(),
			'lagerbestand'     => $p->get_stock_quantity(),
			'gewicht'          => $p->get_weight(),
			'groessen'         => array(),
		);

		foreach ( self::kinder( $p ) as $v ) {
			$daten['groessen'][] = array(
				'id'            => $v->get_id(),
				'bezeichnung'   => self::variante_bezeichnung( $v ),
				'preis'         => $v->get_regular_price(),
				'angebotspreis' => $v->get_sale_price(),
				'lagerbestand'  => $v->get_stock_quantity(),
			);
		}

		return $daten;
	}

	/**
	 * Stand als JSON-Zeichenkette.
	 *
	 * @param int $id Produkt-ID.
	 * @return array
	 */
	protected static function stand_json( int $id ): array {
		$p = wc_get_product( $id );
		return $p ? self::stand( $p ) : array();
	}

	/**
	 * Alte Preise eines Produkts oder einer Variante.
	 *
	 * @param WC_Product $produkt Produkt.
	 * @param int        $v_id    Varianten-ID.
	 * @return array
	 */
	protected static function preis_stand( $produkt, int $v_id ): array {
		$ziel = $v_id ? wc_get_product( $v_id ) : $produkt;
		if ( ! $ziel ) {
			return array();
		}
		return array(
			'variante_id'   => $v_id,
			'bezeichnung'   => self::variante_bezeichnung( $ziel ),
			'regular_price' => $ziel->get_regular_price(),
			'sale_price'    => $ziel->get_sale_price(),
		);
	}

	/**
	 * Kind-Varianten eines Produkts.
	 *
	 * @param WC_Product $p Produkt.
	 * @return array
	 */
	protected static function kinder( $p ): array {
		if ( ! $p->is_type( 'variable' ) ) {
			return array();
		}
		$kinder = array();
		foreach ( $p->get_children() as $kid ) {
			$v = wc_get_product( $kid );
			if ( $v ) {
				$kinder[] = $v;
			}
		}
		return $kinder;
	}

	/**
	 * Kurze Variantenliste (ID, Größe, Preis) für die Auflistung.
	 *
	 * @param WC_Product $p Produkt.
	 * @return array
	 */
	protected static function varianten_kurz( $p ): array {
		$liste = array();
		foreach ( self::kinder( $p ) as $v ) {
			$liste[] = array(
				'id'          => $v->get_id(),
				'bezeichnung' => self::variante_bezeichnung( $v ),
				'preis'       => $v->get_regular_price(),
				'lager'       => $v->get_stock_status(),
			);
		}
		return $liste;
	}

	/**
	 * Ausführliche Variantenliste.
	 *
	 * @param WC_Product $p Produkt.
	 * @return array
	 */
	protected static function varianten_lang( $p ): array {
		$liste = array();
		foreach ( self::kinder( $p ) as $v ) {
			$liste[] = array(
				'id'            => $v->get_id(),
				'bezeichnung'   => self::variante_bezeichnung( $v ),
				'preis'         => $v->get_regular_price(),
				'angebotspreis' => $v->get_sale_price(),
				'lager'         => $v->get_stock_status(),
				'lagerbestand'  => $v->get_stock_quantity(),
				'sku'           => $v->get_sku(),
			);
		}
		return $liste;
	}

	/**
	 * Textform der Varianten für Fehlermeldungen.
	 *
	 * @param WC_Product $p Produkt.
	 * @return string
	 */
	protected static function varianten_text( $p ): string {
		$teile = array();
		foreach ( self::varianten_kurz( $p ) as $v ) {
			$teile[] = sprintf( '%s (id %d, %s)', $v['bezeichnung'], $v['id'], $v['preis'] );
		}
		return implode( ' | ', $teile );
	}

	/**
	 * Bezeichnung einer Variante, z. B. "32cm".
	 *
	 * @param WC_Product $v Variante.
	 * @return string
	 */
	protected static function variante_bezeichnung( $v ): string {
		$teile = array();
		foreach ( (array) $v->get_attributes() as $name => $wert ) {
			$teile[] = is_string( $wert ) && '' !== $wert ? $wert : (string) $name;
		}
		if ( empty( $teile ) ) {
			return $v->get_name();
		}
		return implode( ' / ', $teile );
	}

	/**
	 * Größen-Bezeichnungen aus den Attributen eines Produkts.
	 *
	 * @param WC_Product $p Produkt.
	 * @return array
	 */
	protected static function groessen_bezeichnungen( $p ): array {
		$liste = array();
		foreach ( (array) $p->get_attributes() as $attribut ) {
			if ( ! is_object( $attribut ) ) {
				continue;
			}
			foreach ( (array) $attribut->get_options() as $option ) {
				$term   = get_term( $option );
				$liste[] = $term && ! is_wp_error( $term ) ? $term->name : (string) $option;
			}
		}
		return $liste;
	}

	/**
	 * Kategorienamen eines Produkts.
	 *
	 * @param WC_Product $p Produkt.
	 * @return array
	 */
	protected static function kategorien_namen( $p ): array {
		$namen = array();
		foreach ( (array) $p->get_category_ids() as $cid ) {
			$term = get_term( $cid, 'product_cat' );
			if ( $term && ! is_wp_error( $term ) ) {
				$namen[] = $term->name;
			}
		}
		return $namen;
	}

	/**
	 * Kategorie-IDs aus Namen, fehlende werden angelegt.
	 *
	 * @param array $namen Kategorienamen.
	 * @return array
	 */
	protected static function kategorien_ids( array $namen ): array {
		$ids = array();
		foreach ( $namen as $name ) {
			$name = sanitize_text_field( (string) $name );
			if ( '' === $name ) {
				continue;
			}
			$term = get_term_by( 'name', $name, 'product_cat' );
			if ( ! $term ) {
				$neu = wp_insert_term( $name, 'product_cat' );
				if ( is_wp_error( $neu ) ) {
					continue;
				}
				$ids[] = (int) $neu['term_id'];
				continue;
			}
			$ids[] = (int) $term->term_id;
		}
		return $ids;
	}

	/**
	 * Größen-Varianten schreiben (anlegen oder Preise/Bestand ändern).
	 *
	 * @param int   $produkt_id Produkt-ID.
	 * @param array $groessen   Liste mit bezeichnung/preis/angebotspreis/lagerbestand.
	 * @return array|WP_Error
	 */
	protected static function groessen_schreiben( int $produkt_id, array $groessen ) {
		$produkt = wc_get_product( $produkt_id );
		if ( ! $produkt ) {
			return new WP_Error( 'kiedit_produkt', __( 'Artikel nicht gefunden.', 'wp-ai-edit' ) );
		}

		// Attribut "groesse" pflegen (wie im vorhandenen Katalog).
		$bezeichnungen = array();
		foreach ( $groessen as $g ) {
			if ( ! empty( $g['bezeichnung'] ) ) {
				$bezeichnungen[] = sanitize_text_field( (string) $g['bezeichnung'] );
			}
		}

		$vorhanden = array();
		foreach ( (array) $produkt->get_attributes() as $attribut ) {
			if ( is_object( $attribut ) && 'groesse' === $attribut->get_name() ) {
				$vorhanden = array_map( 'strval', (array) $attribut->get_options() );
			}
		}
		foreach ( $vorhanden as $alt ) {
			if ( ! in_array( $alt, $bezeichnungen, true ) ) {
				$bezeichnungen[] = $alt;
			}
		}

		$attr = new WC_Product_Attribute();
		$attr->set_name( 'groesse' );
		$attr->set_options( $bezeichnungen );
		$attr->set_visible( true );
		$attr->set_variation( true );
		$produkt->set_attributes( array( $attr ) );
		$produkt->save();

		// Bestehende Varianten nach Bezeichnung zuordnen.
		$zuordnung = array();
		foreach ( self::kinder( $produkt ) as $v ) {
			$zuordnung[ self::variante_bezeichnung( $v ) ] = $v;
		}

		$ergebnis = array();
		foreach ( $groessen as $g ) {
			$bez = isset( $g['bezeichnung'] ) ? sanitize_text_field( (string) $g['bezeichnung'] ) : '';
			if ( '' === $bez ) {
				continue;
			}

			$variation = isset( $zuordnung[ $bez ] ) ? $zuordnung[ $bez ] : new WC_Product_Variation();
			$variation->set_parent_id( $produkt_id );
			$variation->set_attributes( array( 'groesse' => $bez ) );

			if ( isset( $g['preis'] ) ) {
				$preis = self::preis_wert( (string) $g['preis'] );
				if ( '' === $preis ) {
					return new WP_Error( 'kiedit_preis', __( 'Ungültiger Preis bei einer Größe.', 'wp-ai-edit' ) );
				}
				$variation->set_regular_price( $preis );
			}
			if ( array_key_exists( 'angebotspreis', $g ) ) {
				$variation->set_sale_price( self::preis_wert( (string) $g['angebotspreis'] ) );
			}
			if ( array_key_exists( 'lagerbestand', $g ) ) {
				$bestand = (int) $g['lagerbestand'];
				if ( $bestand < 0 ) {
					$variation->set_manage_stock( false );
					$variation->set_stock_status( 'instock' );
				} else {
					$variation->set_manage_stock( true );
					$variation->set_stock_quantity( $bestand );
					$variation->set_stock_status( $bestand > 0 ? 'instock' : 'outofstock' );
				}
			}

			$vid          = $variation->save();
			$ergebnis[]   = array(
				'id'          => $vid,
				'bezeichnung' => $bez,
				'preis'       => $variation->get_regular_price(),
			);
		}

		WC_Product_Variable::sync( $produkt_id );

		return $ergebnis;
	}

	/**
	 * Preisangabe in ein sauberes Format bringen ("12,50" -> "12.50").
	 *
	 * @param string $wert Eingabe.
	 * @return string Leer, wenn unbrauchbar.
	 */
	public static function preis_wert( string $wert ): string {
		$wert = trim( $wert );
		if ( '' === $wert ) {
			return '';
		}
		$wert = str_replace( array( ' ', "\u{00a0}", '€', 'EUR', 'eur' ), '', $wert );
		if ( false !== strpos( $wert, ',' ) && false === strpos( $wert, '.' ) ) {
			$wert = str_replace( ',', '.', $wert );
		}
		$wert = preg_replace( '/[^0-9.]/', '', $wert );
		if ( '' === $wert || ! is_numeric( $wert ) ) {
			return '';
		}
		return number_format( (float) $wert, 2, '.', '' );
	}

	/**
	 * Stand aus einer Sicherung wiederherstellen (Preise, Größen, Texte, Status).
	 *
	 * @param int    $id   Produkt-ID.
	 * @param string $json Gespeicherter Stand als JSON.
	 * @return array|WP_Error
	 */
	public static function wiederherstellen( int $id, string $json ) {
		$stand = json_decode( $json, true );
		if ( ! is_array( $stand ) || empty( $stand ) ) {
			return new WP_Error( 'kiedit_sicherung', __( 'Gesicherter Stand ist unlesbar.', 'wp-ai-edit' ) );
		}

		// Sicherung eines einzelnen Preises.
		if ( isset( $stand['preise'] ) && is_array( $stand['preise'] ) ) {
			$v_id = (int) ( $stand['variante_id'] ?? 0 );
			return self::preis_schreiben(
				$id,
				$v_id,
				(string) ( $stand['preise']['regular_price'] ?? '' ),
				(string) ( $stand['preise']['sale_price'] ?? '' )
			);
		}

		// Sicherung des ganzen Artikels.
		if ( isset( $stand['groessen'] ) && is_array( $stand['groessen'] ) ) {
			$groessen = array();
			foreach ( $stand['groessen'] as $g ) {
				$ziel_id = (int) ( $g['id'] ?? 0 );
				if ( ! $ziel_id ) {
					continue;
				}
				$variation = wc_get_product( $ziel_id );
				if ( ! $variation ) {
					continue;
				}
				$variation->set_regular_price( (string) ( $g['preis'] ?? '' ) );
				$variation->set_sale_price( (string) ( $g['angebotspreis'] ?? '' ) );
				$variation->save();
				$groessen[] = array( 'id' => $ziel_id, 'preis' => $variation->get_regular_price() );
			}

			$eingabe = array(
				'id'               => $id,
				'name'             => (string) ( $stand['name'] ?? '' ),
				'beschreibung'     => (string) ( $stand['beschreibung'] ?? '' ),
				'kurzbeschreibung' => (string) ( $stand['kurzbeschreibung'] ?? '' ),
				'status'           => (string) ( $stand['status'] ?? '' ),
				'kategorien'       => (array) ( $stand['kategorien'] ?? array() ),
				'direkt'           => true,
			);
			$r = self::schreiben( $eingabe );

			return array( 'wiederhergestellt' => true, 'id' => $id, 'groessen' => $groessen, 'artikel' => is_wp_error( $r ) ? $r->get_error_message() : 'ok' );
		}

		return new WP_Error( 'kiedit_sicherung', __( 'Unbekannte Sicherungsform.', 'wp-ai-edit' ) );
	}

	/**
	 * Gegenüberstellung für die Vorschau eines Artikel-Vorschlags.
	 *
	 * @param array $vorschlag Vorschlag aus der Vorschlags-Ablage.
	 * @return string HTML.
	 */
	public static function vorschau_tabelle( array $vorschlag ): string {
		$neu = (array) ( $vorschlag['neu'] ?? array() );
		$alt = (array) ( $vorschlag['alt'] ?? array() );
		$id  = (int) ( $vorschlag['ziel']['id'] ?? 0 );

		$paare = array();
		if ( 'set-price' === ( $vorschlag['art'] ?? '' ) ) {
			$ziel_name = (string) ( $alt['bezeichnung'] ?? '' );
			$paare[]   = array(
				'Feld'    => $ziel_name ? sprintf( 'Preis (%s)', $ziel_name ) : 'Preis',
				'Bisher'  => (string) ( $alt['regular_price'] ?? '' ),
				'Künftig' => (string) ( $neu['preis'] ?? '' ),
			);
			if ( array_key_exists( 'angebotspreis', $neu ) ) {
				$paare[] = array(
					'Feld'    => 'Angebotspreis',
					'Bisher'  => (string) ( $alt['sale_price'] ?? '' ),
					'Künftig' => (string) $neu['angebotspreis'],
				);
			}
		} else {
			$felder = array(
				'name'             => 'Name',
				'preis'            => 'Preis',
				'angebotspreis'    => 'Angebotspreis',
				'status'           => 'Status',
				'sku'              => 'Artikelnummer',
				'kurzbeschreibung' => 'Kurzbeschreibung',
				'beschreibung'     => 'Beschreibung',
			);
			foreach ( $felder as $schluessel => $bezeichnung ) {
				if ( ! array_key_exists( $schluessel, $neu ) ) {
					continue;
				}
				$paare[] = array(
					'Feld'    => $bezeichnung,
					'Bisher'  => self::kurz( (string) ( $alt[ $schluessel ] ?? '' ) ),
					'Künftig' => self::kurz( (string) $neu[ $schluessel ] ),
				);
			}
			if ( ! empty( $neu['kategorien'] ) ) {
				$paare[] = array(
					'Feld'    => 'Kategorien',
					'Bisher'  => implode( ', ', (array) ( $alt['kategorien'] ?? array() ) ),
					'Künftig' => implode( ', ', (array) $neu['kategorien'] ),
				);
			}
			if ( array_key_exists( 'lagerbestand', $neu ) ) {
				$paare[] = array(
					'Feld'    => 'Lagerbestand',
					'Bisher'  => (string) ( $alt['lagerbestand'] ?? '' ),
					'Künftig' => (string) $neu['lagerbestand'],
				);
			}
			if ( ! empty( $neu['groessen'] ) && is_array( $neu['groessen'] ) ) {
				foreach ( $neu['groessen'] as $g ) {
					$bez     = (string) ( $g['bezeichnung'] ?? '' );
					$bisher  = '';
					foreach ( (array) ( $alt['groessen'] ?? array() ) as $ag ) {
						if ( (string) ( $ag['bezeichnung'] ?? '' ) === $bez ) {
							$bisher = (string) ( $ag['preis'] ?? '' );
						}
					}
					$paare[] = array(
						'Feld'    => 'Größe ' . $bez,
						'Bisher'  => $bisher,
						'Künftig' => (string) ( $g['preis'] ?? '' ),
					);
				}
			}
		}

		$html = '<table style="width:100%;border-collapse:collapse;font-size:14px">';
		$html .= '<thead><tr><th style="text-align:left;padding:8px;border-bottom:2px solid #ddd">Feld</th>'
			. '<th style="text-align:left;padding:8px;border-bottom:2px solid #ddd">Bisher</th>'
			. '<th style="text-align:left;padding:8px;border-bottom:2px solid #ddd">Künftig</th></tr></thead><tbody>';

		foreach ( $paare as $p ) {
			$gleich = $p['Bisher'] === $p['Künftig'];
			$html  .= '<tr>';
			$html  .= '<td style="padding:8px;border-bottom:1px solid #eee;color:#666">' . esc_html( $p['Feld'] ) . '</td>';
			$html  .= '<td style="padding:8px;border-bottom:1px solid #eee">' . esc_html( $p['Bisher'] ) . '</td>';
			$html  .= '<td style="padding:8px;border-bottom:1px solid #eee;font-weight:' . ( $gleich ? '400' : '600' )
				. ';color:' . ( $gleich ? '#666' : '#0a4b1e' ) . '">' . esc_html( $p['Künftig'] ) . '</td>';
			$html  .= '</tr>';
		}

		$html .= '</tbody></table>';

		if ( $id ) {
			$html .= '<p style="margin-top:20px;font-size:13px">'
				. '<a href="' . esc_url( get_permalink( $id ) ) . '" target="_blank" rel="noopener">Artikel im Shop</a> · '
				. '<a href="' . esc_url( admin_url( 'post.php?post=' . $id . '&action=edit' ) ) . '">Im Backend bearbeiten</a></p>';
		}

		return $html;
	}

	/**
	 * Langtext für die Vorschau kürzen.
	 *
	 * @param string $text Text.
	 * @return string
	 */
	protected static function kurz( string $text ): string {
		$text = trim( wp_strip_all_tags( $text ) );
		if ( strlen( $text ) > 400 ) {
			$text = substr( $text, 0, 400 ) . ' …';
		}
		return $text;
	}

	/**
	 * Protokolleintrag schreiben.
	 *
	 * @param string $name    Fähigkeit.
	 * @param mixed  $eingabe Eingabe.
	 * @param mixed  $ergebnis Ergebnis.
	 * @return void
	 */
	protected static function protokoll( string $name, $eingabe, $ergebnis ): void {
		$log = get_option( 'wp_ai_edit_log', array() );
		if ( ! is_array( $log ) ) {
			$log = array();
		}
		array_unshift(
			$log,
			array(
				'zeit'    => current_time( 'mysql' ),
				'nutzer'  => get_current_user_id(),
				'ability' => $name,
				'eingabe' => (string) wp_json_encode( $eingabe ),
				'status'  => (string) wp_json_encode( $ergebnis ),
			)
		);
		update_option( 'wp_ai_edit_log', array_slice( $log, 0, 200 ), false );
	}
}
