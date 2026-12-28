<?php

/*
 * Fördermassnahmen, Vorlage V8 (28.12.2026, #825), Seite 2. Hintergrund aus scripts/vorlagen_v8.py: ohne Logo, Adresse, Scancode und
 * Schulnamen; diese Angaben setzt App\Transition\Form\FormsV8 aus den Einstellungen (Kopf und Fuss in v8-rahmen.php).
 * Koordinaten in Millimetern ab der linken oberen Ecke, aus den Formularfeldern der Vorlage.
 */

$frame = require __DIR__.'/v8-rahmen.php';

return [
    'template' => 'resources/forms/v8-foerder.pdf',
    'sha256' => 'ef3fc4756fe3d43f14dc3e3078e07a659696f5911611a98e3b2263b0a223f40e',
    'page' => 2,
    'title' => 'Fördermassnahmen',
    'fields' => [
        'family_name' => ['type' => 'text', 'x' => 11.1, 'y' => 66.1, 'w' => 59.3, 'h' => 4.6],
        'given_name' => ['type' => 'text', 'x' => 74.9, 'y' => 66.1, 'w' => 59.3, 'h' => 4.6],
        'born_on' => ['type' => 'text', 'x' => 138.8, 'y' => 66.1, 'w' => 30.7, 'h' => 4.6],
        'class' => ['type' => 'text', 'x' => 174.1, 'y' => 66.1, 'w' => 24.8, 'h' => 4.6],
        'disadvantage_compensation' => ['type' => 'box', 'x' => 10.6, 'y' => 86.4, 'size' => 3.7],
        'disadvantage_compensation_note' => ['type' => 'area', 'x' => 11.1, 'y' => 96.3, 'w' => 187.7, 'h' => 10.3],
        'integrated_special_schooling_since' => ['type' => 'text', 'x' => 85.9, 'y' => 112.2, 'w' => 40.6, 'h' => 4.6],
        'integrated_special_schooling' => ['type' => 'box', 'x' => 10.6, 'y' => 111.9, 'size' => 3.7],
        'integrated_special_schooling_continue' => ['type' => 'box', 'x' => 138.3, 'y' => 111.9, 'size' => 3.7],
        'special_attention_note' => ['type' => 'area', 'x' => 11.1, 'y' => 139.8, 'w' => 187.7, 'h' => 9.3],
        'teacher_place_date' => ['type' => 'text', 'x' => 11.1, 'y' => 165.7, 'w' => 59.3, 'h' => 5.6],
        'second_guardian_present' => ['type' => 'box', 'x' => 112.5, 'y' => 187.6, 'size' => 3.7],
        'second_guardian_absent' => ['type' => 'box', 'x' => 137.6, 'y' => 187.6, 'size' => 3.7],
        'guardian_1_first_name' => ['type' => 'text', 'x' => 58, 'y' => 198.6, 'w' => 30.7, 'h' => 4.6],
        'guardian_1_last_name' => ['type' => 'text', 'x' => 91.9, 'y' => 198.6, 'w' => 34.3, 'h' => 4.6],
        'guardian_2_first_name' => ['type' => 'text', 'x' => 130.7, 'y' => 198.6, 'w' => 30.7, 'h' => 4.6],
        'guardian_2_last_name' => ['type' => 'text', 'x' => 164.5, 'y' => 198.6, 'w' => 34.3, 'h' => 4.6],
        'completeness_place_date' => ['type' => 'text', 'x' => 11.1, 'y' => 222.2, 'w' => 42.4, 'h' => 5.6],
        'records_access_place_date' => ['type' => 'text', 'x' => 11.1, 'y' => 272.9, 'w' => 42.4, 'h' => 5.6],
        // Hinweis mit dem Namen der Schule (Einstellungen)
        'header_special_needs_note' => ['type' => 'text', 'x' => 10.6, 'y' => 129, 'w' => 188.7, 'h' => 4.6, 'size' => 9.4, 'font' => 'helvetica', 'style' => '', 'color' => [18, 46, 71]],
    ] + $frame['fields'],
    'signatures' => [
        'teacher_special_needs' => ['label' => 'Lehrperson(en) der 6. Klasse', 'page' => 2, 'x' => 74.4, 'y' => 153.4, 'width' => 124.9, 'height' => 18.3],
        'parents_completeness' => ['label' => 'Erziehungsberechtigte Person 1 (Vollständigkeit)', 'page' => 2, 'x' => 57.5, 'y' => 209.9, 'width' => 69.1, 'height' => 18.3],
        'parents_completeness_2' => ['label' => 'Erziehungsberechtigte Person 2 (Vollständigkeit)', 'page' => 2, 'x' => 130.2, 'y' => 209.9, 'width' => 69.1, 'height' => 18.3],
        'parents_records_access' => ['label' => 'Erziehungsberechtigte Person 1 (Abklärungsakten)', 'page' => 2, 'x' => 57.5, 'y' => 260.6, 'width' => 69.1, 'height' => 18.3],
        'parents_records_access_2' => ['label' => 'Erziehungsberechtigte Person 2 (Abklärungsakten)', 'page' => 2, 'x' => 130.2, 'y' => 260.6, 'width' => 69.1, 'height' => 18.3],
    ],
] + $frame;
