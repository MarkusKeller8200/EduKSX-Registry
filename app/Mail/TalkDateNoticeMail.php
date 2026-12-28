<?php

namespace App\Mail;

use App\Mail\Templates\MailTemplateCatalog;
use App\Mail\Templates\TemplatedMail;
use Illuminate\Mail\Mailable;

/**
 * Datum des Standortgesprächs an eine dafür freigegebene Lehrperson der Sek (#744, U103): nur Schulhaus, Klassenlehrperson und Datum.
 * Weder Kind noch Klasse und kein Link; alles Weitere besprechen die beiden direkt.
 */
final class TalkDateNoticeMail extends Mailable
{
    use RoutedMail;
    use TemplatedMail;

    public function __construct(
        public readonly string $date,
        public readonly string $schoolHouse,
        public readonly string $classTeacher,
    ) {}

    protected function template(): array
    {
        return ['standortgespraech', MailTemplateCatalog::STANDARD];
    }

    protected function templateValues(): array
    {
        return ['datum' => $this->date, 'schulhaus' => $this->schoolHouse, 'klassenlehrperson' => $this->classTeacher];
    }

    public function mailGroup(): MailGroup
    {
        return MailGroup::Notices;
    }
}
