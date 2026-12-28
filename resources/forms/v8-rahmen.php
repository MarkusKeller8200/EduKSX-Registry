<?php

/*
 * Kopf und Fuss aller Seiten V8 (#825): Logo oder Name der Schule, Dokumentcode oben rechts (24 mm), Fusszeile mit Adresse und
 * Lesehilfe. Einträge fett (`style`), leere Felder mit «-» (`dash`), Kästchen immer gezeichnet (Feldart box).
 */

return [
    'style' => 'B',
    'dash' => true,
    'fields' => [
        'header_logo' => ['type' => 'logo', 'x' => 10.6, 'y' => 7, 'w' => 110, 'h' => 15, 'align' => 'L'],
        'header_name' => ['type' => 'text', 'x' => 10.6, 'y' => 10, 'w' => 150, 'h' => 8, 'size' => 14, 'font' => 'helvetica', 'color' => [18, 46, 71]],
        'header_legend' => ['type' => 'text', 'x' => 10.6, 'y' => 282.9, 'w' => 122, 'h' => 3, 'size' => 6.5, 'font' => 'helvetica', 'style' => '', 'color' => [61, 87, 107]],
        'header_address' => ['type' => 'text', 'x' => 10.6, 'y' => 285.7, 'w' => 122, 'h' => 4, 'size' => 9, 'font' => 'helvetica', 'style' => '', 'color' => [61, 87, 107]],
        'header_contact' => ['type' => 'text', 'x' => 10.6, 'y' => 289.8, 'w' => 122, 'h' => 4, 'size' => 9, 'font' => 'helvetica', 'style' => '', 'color' => [61, 87, 107]],
    ],
    // QR 20 mm mit Ruhezone, darunter der Code in 8 pt (die Vorlage lässt nur 24 mm Breite); Seitenzahl nur im QR
    'code' => ['qr' => ['x' => 177.3, 'y' => 22.5, 'size' => 20], 'text' => ['x' => 175.3, 'y' => 43.6], 'size' => 8.0, 'label' => false, 'page' => true],
];
