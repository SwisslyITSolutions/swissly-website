<?php
/**
 * Stellt sicher, dass die Mail-Labels im Handler ALLE Katalog-IDs abdecken.
 * Aufruf: php tests/php/report-labels.test.php
 */
declare(strict_types=1);

// Handler nicht ausfuehren, nur Funktionen laden:
define('SWY_WC_NO_RUN', true);
require __DIR__ . '/../../public/check-handler.php';

$ids   = array_keys(swy_check_catalog());
$fails = 0;
foreach (['de', 'en'] as $lang) {
    $labels = swy_wc_check_labels($lang);
    foreach ($ids as $id) {
        if (!isset($labels[$id]) || trim($labels[$id]) === '') {
            echo "FAIL  label fehlt: $lang/$id\n";
            $fails++;
        }
    }
    foreach (array_keys($labels) as $id) {
        if (!in_array($id, $ids, true)) {
            echo "FAIL  unbekannte id: $lang/$id\n";
            $fails++;
        }
    }
}
echo $fails === 0 ? "ok  alle labels vollstaendig (de+en)\n" : "$fails Fehler\n";
exit($fails === 0 ? 0 : 1);
