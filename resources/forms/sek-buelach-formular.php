<?php

/*
 * Formular «Übertritt Primarstufe – dreiteilige Sekundarschule» der Sek Bülach, Vorderseite (Scan, U26/U27).
 * Koordinaten in Millimetern ab der linken oberen Ecke (A4), vermessen an der Vorlage (Linien und Kästchen).
 * Prüfsumme der Vorlage: Test FormLayoutTest; Felder und Werte: App\Transition\Form\FormPdf.
 */

return [
    'template' => 'resources/vorlagen/uebertrittsformular_sek_buelach.pdf',
    'sha256' => '574247e739e359026c8df6709b4ea3eed0254b31b6890a4bad48b06c39797ff0',
    'page' => 1,
    'title' => 'Übertritt Primarstufe – dreiteilige Sekundarschule',
    'fields' => [
        // Personalien (K1; K2 nur mit transition_students.read_personal, AHV nur mit read_ahv)
        'family_name' => ['type' => 'text', 'x' => 39.7, 'y' => 49.9, 'w' => 57.8, 'h' => 4.2],
        'given_name' => ['type' => 'text', 'x' => 124.4, 'y' => 49.4, 'w' => 61.1, 'h' => 4.2],
        'born_on' => ['type' => 'text', 'x' => 39.7, 'y' => 54.4, 'w' => 57.8, 'h' => 4.2],
        'social_security_number' => ['type' => 'text', 'x' => 124.4, 'y' => 53.8, 'w' => 61.1, 'h' => 4.2],
        'nationality' => ['type' => 'text', 'x' => 39.7, 'y' => 59.4, 'w' => 57.8, 'h' => 4.2],
        'first_language' => ['type' => 'text', 'x' => 124.4, 'y' => 59.4, 'w' => 61.1, 'h' => 4.2],
        'father' => ['type' => 'text', 'x' => 39.7, 'y' => 66.5, 'w' => 57.8, 'h' => 4.2],
        'father_email' => ['type' => 'text', 'x' => 124.6, 'y' => 65.9, 'w' => 60.9, 'h' => 4.2],
        'mother' => ['type' => 'text', 'x' => 39.7, 'y' => 71.6, 'w' => 57.8, 'h' => 4.2],
        'mother_email' => ['type' => 'text', 'x' => 124.8, 'y' => 70.8, 'w' => 60.7, 'h' => 4.2],
        'address' => ['type' => 'text', 'x' => 39.9, 'y' => 76.7, 'w' => 57.6, 'h' => 4.2],
        'father_mobile' => ['type' => 'text', 'x' => 124.8, 'y' => 75.9, 'w' => 60.7, 'h' => 4.2],
        'phone' => ['type' => 'text', 'x' => 39.9, 'y' => 81.4, 'w' => 57.6, 'h' => 4.2],
        'mother_mobile' => ['type' => 'text', 'x' => 124.3, 'y' => 80.6, 'w' => 61.2, 'h' => 4.2],
        // Zuteilungsentscheid 1
        'ze1_division_a' => ['type' => 'check', 'x' => 73.7, 'y' => 103.4, 'size' => 3.2],
        'ze1_division_b' => ['type' => 'check', 'x' => 92.8, 'y' => 103.3, 'size' => 3.2],
        'ze1_division_c' => ['type' => 'check', 'x' => 111.9, 'y' => 103.1, 'size' => 3.2],
        'gymnasium' => ['type' => 'check', 'x' => 73.7, 'y' => 108.8, 'size' => 3.2],
        'private_school' => ['type' => 'check', 'x' => 111.8, 'y' => 108.6, 'size' => 3.2],
        'ze1_place_date' => ['type' => 'text', 'x' => 40.4, 'y' => 120.6, 'w' => 55.1, 'h' => 4.2],
        'school_class_teachers' => ['type' => 'text', 'x' => 90.7, 'y' => 127.2, 'w' => 94.8, 'h' => 4.2],
        // Elterngespräch
        'conversation_on' => ['type' => 'text', 'x' => 92.8, 'y' => 142.6, 'w' => 32.8, 'h' => 4.2, 'align' => 'C'],
        'ze1_agreed' => ['type' => 'check', 'x' => 81.0, 'y' => 149.9, 'size' => 3.2],
        'ze1_disagreed' => ['type' => 'check', 'x' => 81.0, 'y' => 154.1, 'size' => 3.2],
        'conversation_place_date' => ['type' => 'text', 'x' => 40.5, 'y' => 168.0, 'w' => 31.0, 'h' => 4.2],
        // Elterngespräch bei Uneinigkeit
        'second_conversation_on' => ['type' => 'text', 'x' => 121.8, 'y' => 190.0, 'w' => 40.3, 'h' => 4.2, 'align' => 'C'],
        'second_conversation_place_date' => ['type' => 'text', 'x' => 40.5, 'y' => 207.3, 'w' => 35.0, 'h' => 4.2],
        // Zuteilungsentscheid 2
        'ze2_division_a' => ['type' => 'check', 'x' => 131.6, 'y' => 240.2, 'size' => 3.2],
        'ze2_division_b' => ['type' => 'check', 'x' => 150.9, 'y' => 240.0, 'size' => 3.2],
        'ze2_division_c' => ['type' => 'check', 'x' => 169.8, 'y' => 239.9, 'size' => 3.2],
        'ze2_place_date' => ['type' => 'text', 'x' => 40.6, 'y' => 245.1, 'w' => 35.9, 'h' => 4.2],
        'ze2_agreed' => ['type' => 'check', 'x' => 77.0, 'y' => 254.8, 'size' => 3.2],
        'ze2_disagreed' => ['type' => 'check', 'x' => 77.0, 'y' => 259.1, 'size' => 3.2],
        'ze2_parents_place_date' => ['type' => 'text', 'x' => 40.6, 'y' => 271.4, 'w' => 35.9, 'h' => 4.2],
        // «Angaben zu Stütz- und Fördermassnahmen / Nachteilsausgleich siehe Rückseite» (Auflage 210)
        'special_needs_hint' => ['type' => 'check', 'x' => 62.5, 'y' => 283.0, 'size' => 3.2],
    ],
];
