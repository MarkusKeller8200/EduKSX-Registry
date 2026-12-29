<?php

/*
 * Personaldaten, Vorlage V8 (28.12.2026, #825), Seite 2. Hintergrund aus scripts/vorlagen_v8.py: ohne Logo, Adresse, Scancode und
 * Schulnamen; diese Angaben setzt App\Transition\Form\FormsV8 aus den Einstellungen (Kopf und Fuss in v8-rahmen.php).
 * Koordinaten in Millimetern ab der linken oberen Ecke, aus den Formularfeldern der Vorlage.
 */

$frame = require __DIR__.'/v8-rahmen.php';

return [
    'template' => 'resources/forms/v8-personal.pdf',
    'sha256' => '8afd26d7544332b20367f5d2b7dcd53c5b537c0446eeae06f43559ff43f13dd4',
    'page' => 2,
    'title' => 'Personaldaten',
    'fields' => [
        'family_name' => ['type' => 'text', 'x' => 11.1, 'y' => 56.8, 'w' => 59.3, 'h' => 4.6],
        'given_name' => ['type' => 'text', 'x' => 74.9, 'y' => 56.8, 'w' => 59.3, 'h' => 4.6],
        'born_on' => ['type' => 'text', 'x' => 138.8, 'y' => 56.8, 'w' => 60, 'h' => 4.6],
        'guardian_1_last_name' => ['type' => 'text', 'x' => 11.1, 'y' => 78.1, 'w' => 59.3, 'h' => 4.6],
        'guardian_1_first_name' => ['type' => 'text', 'x' => 74.9, 'y' => 78.1, 'w' => 59.3, 'h' => 4.6],
        'guardian_1_relationship' => ['type' => 'text', 'x' => 138.8, 'y' => 78.1, 'w' => 60, 'h' => 4.6],
        'guardian_1_all_given_names' => ['type' => 'text', 'x' => 11.1, 'y' => 88, 'w' => 59.3, 'h' => 4.6],
        'guardian_1_call_name' => ['type' => 'text', 'x' => 74.9, 'y' => 88, 'w' => 59.3, 'h' => 4.6],
        'guardian_1_salutation' => ['type' => 'text', 'x' => 138.8, 'y' => 88, 'w' => 27.6, 'h' => 4.6],
        'guardian_1_title' => ['type' => 'text', 'x' => 170.9, 'y' => 88, 'w' => 27.9, 'h' => 4.6],
        'guardian_1_born_on' => ['type' => 'text', 'x' => 11.1, 'y' => 98, 'w' => 27.6, 'h' => 4.6],
        'guardian_1_gender' => ['type' => 'text', 'x' => 43.2, 'y' => 98, 'w' => 27.2, 'h' => 4.6],
        'guardian_1_address_type' => ['type' => 'text', 'x' => 74.9, 'y' => 98, 'w' => 59.3, 'h' => 4.6],
        'guardian_1_care_of' => ['type' => 'text', 'x' => 138.8, 'y' => 98, 'w' => 60, 'h' => 4.6],
        'guardian_1_street_address' => ['type' => 'text', 'x' => 11.1, 'y' => 107.9, 'w' => 59.3, 'h' => 4.6],
        'guardian_1_postal_code' => ['type' => 'text', 'x' => 74.9, 'y' => 107.9, 'w' => 18, 'h' => 4.6],
        'guardian_1_locality' => ['type' => 'text', 'x' => 97.5, 'y' => 107.9, 'w' => 36.7, 'h' => 4.6],
        'guardian_1_country' => ['type' => 'text', 'x' => 138.8, 'y' => 107.9, 'w' => 60, 'h' => 4.6],
        'guardian_1_mobile_phone' => ['type' => 'text', 'x' => 11.1, 'y' => 117.9, 'w' => 59.3, 'h' => 4.6],
        'guardian_1_phone' => ['type' => 'text', 'x' => 74.9, 'y' => 117.9, 'w' => 59.3, 'h' => 4.6],
        'guardian_1_work_phone' => ['type' => 'text', 'x' => 138.8, 'y' => 117.9, 'w' => 60, 'h' => 4.6],
        'guardian_1_email' => ['type' => 'text', 'x' => 11.1, 'y' => 127.9, 'w' => 91.6, 'h' => 4.6],
        'guardian_1_work_email' => ['type' => 'text', 'x' => 107.2, 'y' => 127.9, 'w' => 91.6, 'h' => 4.6],
        'guardian_1_custody_yes' => ['type' => 'box', 'x' => 56.4, 'y' => 137.5, 'size' => 3.7],
        'guardian_1_custody_no' => ['type' => 'box', 'x' => 73, 'y' => 137.5, 'size' => 3.7],
        'guardian_1_correspondence_yes' => ['type' => 'box', 'x' => 152.4, 'y' => 137.5, 'size' => 3.7],
        'guardian_1_correspondence_no' => ['type' => 'box', 'x' => 169, 'y' => 137.5, 'size' => 3.7],
        'guardian_2_last_name' => ['type' => 'text', 'x' => 11.1, 'y' => 158.1, 'w' => 59.3, 'h' => 4.6],
        'guardian_2_first_name' => ['type' => 'text', 'x' => 74.9, 'y' => 158.1, 'w' => 59.3, 'h' => 4.6],
        'guardian_2_relationship' => ['type' => 'text', 'x' => 138.8, 'y' => 158.1, 'w' => 60, 'h' => 4.6],
        'guardian_2_all_given_names' => ['type' => 'text', 'x' => 11.1, 'y' => 168, 'w' => 59.3, 'h' => 4.6],
        'guardian_2_call_name' => ['type' => 'text', 'x' => 74.9, 'y' => 168, 'w' => 59.3, 'h' => 4.6],
        'guardian_2_salutation' => ['type' => 'text', 'x' => 138.8, 'y' => 168, 'w' => 27.6, 'h' => 4.6],
        'guardian_2_title' => ['type' => 'text', 'x' => 170.9, 'y' => 168, 'w' => 27.9, 'h' => 4.6],
        'guardian_2_born_on' => ['type' => 'text', 'x' => 11.1, 'y' => 178, 'w' => 27.6, 'h' => 4.6],
        'guardian_2_gender' => ['type' => 'text', 'x' => 43.2, 'y' => 178, 'w' => 27.2, 'h' => 4.6],
        'guardian_2_address_type' => ['type' => 'text', 'x' => 74.9, 'y' => 178, 'w' => 59.3, 'h' => 4.6],
        'guardian_2_care_of' => ['type' => 'text', 'x' => 138.8, 'y' => 178, 'w' => 60, 'h' => 4.6],
        'guardian_2_street_address' => ['type' => 'text', 'x' => 11.1, 'y' => 187.9, 'w' => 59.3, 'h' => 4.6],
        'guardian_2_postal_code' => ['type' => 'text', 'x' => 74.9, 'y' => 187.9, 'w' => 18, 'h' => 4.6],
        'guardian_2_locality' => ['type' => 'text', 'x' => 97.5, 'y' => 187.9, 'w' => 36.7, 'h' => 4.6],
        'guardian_2_country' => ['type' => 'text', 'x' => 138.8, 'y' => 187.9, 'w' => 60, 'h' => 4.6],
        'guardian_2_mobile_phone' => ['type' => 'text', 'x' => 11.1, 'y' => 197.9, 'w' => 59.3, 'h' => 4.6],
        'guardian_2_phone' => ['type' => 'text', 'x' => 74.9, 'y' => 197.9, 'w' => 59.3, 'h' => 4.6],
        'guardian_2_work_phone' => ['type' => 'text', 'x' => 138.8, 'y' => 197.9, 'w' => 60, 'h' => 4.6],
        'guardian_2_email' => ['type' => 'text', 'x' => 11.1, 'y' => 207.9, 'w' => 91.6, 'h' => 4.6],
        'guardian_2_work_email' => ['type' => 'text', 'x' => 107.2, 'y' => 207.9, 'w' => 91.6, 'h' => 4.6],
        'guardian_2_custody_yes' => ['type' => 'box', 'x' => 56.4, 'y' => 217.5, 'size' => 3.7],
        'guardian_2_custody_no' => ['type' => 'box', 'x' => 73, 'y' => 217.5, 'size' => 3.7],
        'guardian_2_correspondence_yes' => ['type' => 'box', 'x' => 152.4, 'y' => 217.5, 'size' => 3.7],
        'guardian_2_correspondence_no' => ['type' => 'box', 'x' => 169, 'y' => 217.5, 'size' => 3.7],
    ] + $frame['fields'],
] + $frame;
