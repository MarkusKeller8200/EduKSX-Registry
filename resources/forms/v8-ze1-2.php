<?php

/*
 * Zuteilungsentscheid 1, Vorlage V8 (28.12.2026, #825), Seite 2. Hintergrund aus scripts/vorlagen_v8.py: ohne Logo, Adresse, Scancode und
 * Schulnamen; diese Angaben setzt App\Transition\Form\FormsV8 aus den Einstellungen (Kopf und Fuss in v8-rahmen.php).
 * Koordinaten in Millimetern ab der linken oberen Ecke, aus den Formularfeldern der Vorlage.
 */

$frame = require __DIR__.'/v8-rahmen.php';

return [
    'template' => 'resources/forms/v8-ze1.pdf',
    'sha256' => '089366dc6948c982d68a043ee2db5cbccd37fe9ff4268081e43e542daabe07d0',
    'page' => 2,
    'title' => 'Zuteilungsentscheid 1',
    'fields' => [
        'family_name' => ['type' => 'text', 'x' => 11.1, 'y' => 66.1, 'w' => 59.3, 'h' => 4.6],
        'given_name' => ['type' => 'text', 'x' => 74.9, 'y' => 66.1, 'w' => 59.3, 'h' => 4.6],
        'born_on' => ['type' => 'text', 'x' => 138.8, 'y' => 66.1, 'w' => 30.7, 'h' => 4.6],
        'class' => ['type' => 'text', 'x' => 174.1, 'y' => 66.1, 'w' => 24.8, 'h' => 4.6],
        'conversation_on' => ['type' => 'text', 'x' => 11.1, 'y' => 101.3, 'w' => 59.3, 'h' => 4.6],
        'conversation_remark' => ['type' => 'area', 'x' => 74.9, 'y' => 95, 'w' => 123.9, 'h' => 11.3],
        'conversation_place_date' => ['type' => 'text', 'x' => 11.1, 'y' => 125.6, 'w' => 59.3, 'h' => 5.6],
        'agreed' => ['type' => 'box', 'x' => 10.6, 'y' => 143.1, 'size' => 3.7],
        'disagreed' => ['type' => 'box', 'x' => 10.6, 'y' => 149.1, 'size' => 3.7],
        'second_guardian_present' => ['type' => 'box', 'x' => 112.5, 'y' => 159.7, 'size' => 3.7],
        'second_guardian_absent' => ['type' => 'box', 'x' => 137.6, 'y' => 159.7, 'size' => 3.7],
        'guardian_1_first_name' => ['type' => 'text', 'x' => 58, 'y' => 170.7, 'w' => 30.7, 'h' => 4.6],
        'guardian_1_last_name' => ['type' => 'text', 'x' => 91.9, 'y' => 170.7, 'w' => 34.3, 'h' => 4.6],
        'guardian_2_first_name' => ['type' => 'text', 'x' => 130.7, 'y' => 170.7, 'w' => 30.7, 'h' => 4.6],
        'guardian_2_last_name' => ['type' => 'text', 'x' => 164.5, 'y' => 170.7, 'w' => 34.3, 'h' => 4.6],
        'parents_place_date' => ['type' => 'text', 'x' => 11.1, 'y' => 194.6, 'w' => 42.4, 'h' => 5.6],
    ] + $frame['fields'],
    'signatures' => [
        'ze1_teacher_conversation' => ['label' => 'Klassenlehrperson (Elterngespräch)', 'page' => 2, 'x' => 74.4, 'y' => 113.3, 'width' => 124.9, 'height' => 18.3],
        'ze1_parents' => ['label' => 'Erziehungsberechtigte Person 1', 'page' => 2, 'x' => 57.5, 'y' => 182.3, 'width' => 69.1, 'height' => 18.3],
        'ze1_parents_2' => ['label' => 'Erziehungsberechtigte Person 2', 'page' => 2, 'x' => 130.2, 'y' => 182.3, 'width' => 69.1, 'height' => 18.3],
    ],
] + $frame;
