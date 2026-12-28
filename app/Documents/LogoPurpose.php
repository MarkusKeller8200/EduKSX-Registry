<?php

namespace App\Documents;

/** Wofür ein Logo gilt (#812): Kopf der Briefe und PDF oder unter der Signatur der Mails. Je Absender höchstens eines je Zweck. */
enum LogoPurpose: string
{
    case Document = 'document';
    case Mail = 'mail';
}
