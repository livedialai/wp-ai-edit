# Änderungen

## 1.3.1 — 24.12.2026

Sicherheit: Rechteprüfung beim Anwenden von Vorschlägen, sichere Abrufe, Fernzugriffsschalter.

- **Rechte beim Anwenden:** `WP_AI_Edit_Workflow::anwenden()` prüft jetzt je
  Vorschlagsart die nötige Berechtigung erneut (`manage_options` für
  `set-options`/`set-plugin-setting`, `manage_woocommerce`/`edit_products` für
  `set-product`/`set-price`, `edit_post` für `update-page`). Bisher lief die
  Ausführung mit `direkt=true` an den Berechtigungs-Callbacks vorbei — ein
  Redakteur konnte einen vom Administrator eingereihten Vorschlag anwenden.
- **Design-Abruf:** `WP_AI_Edit_Inspector::analysiere()` nutzt
  `wp_safe_remote_get()` statt `wp_remote_get()`, damit ein Redirect nicht auf
  interne Adressen (Loopback, privates Netz) führt.
- **Fernzugriffsschalter wirkt:** `WP_AI_Edit_Fernzugriff::erlaubt()` liest die
  Einstellung aus `wp_ai_edit` (wie das Formular schreibt) statt aus der nie
  geschriebenen Option `wp_ai_edit_settings`. Ist der Schalter aus, blockiert
  `rest_authentication_errors` Fernzugriffe per Anwendungspasswort (HTTP 403).
- **Anmeldung der Installation:** `melden` ist standardmäßig aus (war an).
  Beschreibung in der README ergänzt.

## 1.3.0 — 01.10.2026

Shop-Artikel: Fähigkeiten für WooCommerce-Produkte (`list-products`,
`get-product`, `set-product`, `set-price`).

