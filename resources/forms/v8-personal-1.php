<?php

/*
 * Personaldaten, Vorlage V8 (28.12.2026, #825), Seite 1. Hintergrund aus scripts/vorlagen_v8.py: ohne Logo, Adresse, Scancode und
 * Schulnamen; diese Angaben setzt App\Transition\Form\FormsV8 aus den Einstellungen (Kopf und Fuss in v8-rahmen.php).
 * Koordinaten in Millimetern ab der linken oberen Ecke, aus den Formularfeldern der Vorlage.
 */

$frame = require __DIR__.'/v8-rahmen.php';

return [
    'template' => 'resources/forms/v8-personal.pdf',
    'sha256' => 'bc18e4a0e781272f08dcf63b6a48a1d74ed1a9bf57a665b6ec90bb4ad6d908f5',
    'page' => 1,
    'title' => 'Personaldaten',
    'fields' => [
        'family_name' => ['type' => 'text', 'x' => 11.1, 'y' => 64.4, 'w' => 59.3, 'h' => 4.6],
        'given_name' => ['type' => 'text', 'x' => 74.9, 'y' => 64.4, 'w' => 59.3, 'h' => 4.6],
        'call_name' => ['type' => 'text', 'x' => 138.8, 'y' => 64.4, 'w' => 60, 'h' => 4.6],
        'all_given_names' => ['type' => 'text', 'x' => 11.1, 'y' => 76, 'w' => 59.3, 'h' => 4.6],
        'salutation' => ['type' => 'text', 'x' => 74.9, 'y' => 76, 'w' => 27.6, 'h' => 4.6],
        'title' => ['type' => 'text', 'x' => 107, 'y' => 76, 'w' => 27.2, 'h' => 4.6],
        'gender' => ['type' => 'text', 'x' => 138.8, 'y' => 76, 'w' => 60, 'h' => 4.6],
        'born_on' => ['type' => 'text', 'x' => 11.1, 'y' => 87.7, 'w' => 59.3, 'h' => 4.6],
        'social_security_number' => ['type' => 'text', 'x' => 74.9, 'y' => 87.7, 'w' => 59.3, 'h' => 4.6],
        'external_ref' => ['type' => 'text', 'x' => 138.8, 'y' => 87.7, 'w' => 60, 'h' => 4.6],
        'nationality' => ['type' => 'text', 'x' => 11.1, 'y' => 99.3, 'w' => 59.3, 'h' => 4.6],
        'origin_country' => ['type' => 'text', 'x' => 74.9, 'y' => 99.3, 'w' => 59.3, 'h' => 4.6],
        'place_of_origin' => ['type' => 'text', 'x' => 138.8, 'y' => 99.3, 'w' => 60, 'h' => 4.6],
        'first_language' => ['type' => 'text', 'x' => 11.1, 'y' => 110.9, 'w' => 59.3, 'h' => 4.6],
        'colloquial_language' => ['type' => 'text', 'x' => 74.9, 'y' => 110.9, 'w' => 59.3, 'h' => 4.6],
        'image_use' => ['type' => 'text', 'x' => 138.8, 'y' => 110.9, 'w' => 60, 'h' => 4.6],
        'street_address' => ['type' => 'text', 'x' => 11.1, 'y' => 122.5, 'w' => 91.4, 'h' => 4.6],
        'postal_code' => ['type' => 'text', 'x' => 107, 'y' => 122.5, 'w' => 27.2, 'h' => 4.6],
        'locality' => ['type' => 'text', 'x' => 138.8, 'y' => 122.5, 'w' => 60, 'h' => 4.6],
        'address_type' => ['type' => 'text', 'x' => 11.1, 'y' => 134.1, 'w' => 59.3, 'h' => 4.6],
        'country' => ['type' => 'text', 'x' => 74.9, 'y' => 134.1, 'w' => 59.3, 'h' => 4.6],
        'moved_in_on' => ['type' => 'text', 'x' => 138.8, 'y' => 134.1, 'w' => 60, 'h' => 4.6],
        'email' => ['type' => 'text', 'x' => 11.1, 'y' => 145.8, 'w' => 91.4, 'h' => 4.6],
        'phone' => ['type' => 'text', 'x' => 107, 'y' => 145.8, 'w' => 43.1, 'h' => 4.6],
        'mobile_phone' => ['type' => 'text', 'x' => 154.7, 'y' => 145.8, 'w' => 44.2, 'h' => 4.6],
        'municipality' => ['type' => 'text', 'x' => 11.1, 'y' => 168, 'w' => 59.3, 'h' => 4.6],
        'school' => ['type' => 'text', 'x' => 74.9, 'y' => 168, 'w' => 59.3, 'h' => 4.6],
        'class' => ['type' => 'text', 'x' => 138.8, 'y' => 168, 'w' => 23.7, 'h' => 4.6],
        'division' => ['type' => 'text', 'x' => 167, 'y' => 168, 'w' => 31.8, 'h' => 4.6],
        'curriculum' => ['type' => 'text', 'x' => 11.1, 'y' => 179.6, 'w' => 59.3, 'h' => 4.6],
        'curriculum_status' => ['type' => 'text', 'x' => 74.9, 'y' => 179.6, 'w' => 59.3, 'h' => 4.6],
        'bista_school_type' => ['type' => 'text', 'x' => 138.8, 'y' => 179.6, 'w' => 60, 'h' => 4.6],
        'external_school' => ['type' => 'text', 'x' => 11.1, 'y' => 191.2, 'w' => 43.5, 'h' => 4.6],
        'previous_school_location' => ['type' => 'text', 'x' => 59.1, 'y' => 191.2, 'w' => 43.5, 'h' => 4.6],
        'entry_on' => ['type' => 'text', 'x' => 107.2, 'y' => 191.2, 'w' => 43.5, 'h' => 4.6],
        'kindergarten_entry_on' => ['type' => 'text', 'x' => 155.3, 'y' => 191.2, 'w' => 43.5, 'h' => 4.6],
        'teacher_family_name' => ['type' => 'text', 'x' => 11.1, 'y' => 213.5, 'w' => 43.4, 'h' => 4.6],
        'teacher_given_name' => ['type' => 'text', 'x' => 59.1, 'y' => 213.5, 'w' => 43.4, 'h' => 4.6],
        'teacher_phone' => ['type' => 'text', 'x' => 107, 'y' => 213.5, 'w' => 27.2, 'h' => 4.6],
        'teacher_email' => ['type' => 'text', 'x' => 138.8, 'y' => 213.5, 'w' => 60, 'h' => 4.6],
        'emergency1_person' => ['type' => 'text', 'x' => 11.1, 'y' => 236.7, 'w' => 91.6, 'h' => 4.6],
        'emergency1_phone' => ['type' => 'text', 'x' => 107.2, 'y' => 236.7, 'w' => 91.6, 'h' => 4.6],
        'emergency2_person' => ['type' => 'text', 'x' => 11.1, 'y' => 248.3, 'w' => 91.6, 'h' => 4.6],
        'emergency2_phone' => ['type' => 'text', 'x' => 107.2, 'y' => 248.3, 'w' => 91.6, 'h' => 4.6],
        'placement_requests_due' => ['type' => 'text', 'x' => 154, 'y' => 271.6, 'w' => 44.9, 'h' => 4.6],
        // Satz mit der Adresse für Gesuche (Einstellungen)
        'header_requests' => ['type' => 'text', 'x' => 10.6, 'y' => 265.2, 'w' => 140, 'h' => 4.6, 'size' => 9.3, 'font' => 'helvetica', 'style' => '', 'color' => [18, 46, 71]],
    ] + $frame['fields'],
] + $frame;
