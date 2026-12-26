<?php

namespace App\Mail;

use App\Mail\Templates\MailTemplateCatalog;
use App\Mail\Templates\TemplatedMail;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Attachment;

/**
 * Vereinbarung als PDF an die Funktions-E-Mail der Primarschulgemeinde (#585, Auflage 1622): keine Daten von Kindern,
 * kein Link. Sofort gesendet durch `App\Documents\MunicipalityAgreement`, nicht über die Warteschlange.
 */
final class AgreementMail extends Mailable
{
    use RoutedMail;
    use TemplatedMail;

    public function __construct(
        public readonly string $municipality,
        private readonly string $pdf,
        private readonly string $filename,
    ) {}

    /** @return list<Attachment> */
    public function attachments(): array
    {
        $bytes = $this->pdf;

        return [Attachment::fromData(fn (): string => $bytes, $this->filename)->withMime('application/pdf')];
    }

    protected function template(): array
    {
        return ['vereinbarung-primar', MailTemplateCatalog::STANDARD];
    }

    protected function templateValues(): array
    {
        return ['gemeinde' => $this->municipality];
    }

    public function mailGroup(): MailGroup
    {
        return MailGroup::Notices;
    }
}
