<?php

namespace App\Mail\Templates;

use App\Documents\DocumentLogo;
use App\Models\SendingMunicipality;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * Mail aus einer Vorlage (#315): Betreff und Text aus `MailTemplates`, als reiner Text (`mail.custom-text`) und als HTML
 * aus derselben Vorlage (`mail.custom-html`, #579).
 *
 * Die Signatur wird beim Erstellen festgelegt (`signedBy`): Mails zu einer Schulgemeinde tragen die Signatur der
 * Schulverwaltung Primar dieser Gemeinde, sonst bzw. ohne eigene Signatur die der Schulverwaltung Sek.
 */
trait TemplatedMail
{
    /** Signatur der Schulverwaltung Primar; null = Signatur der Sek. */
    public ?string $signatureText = null;

    /** @var array{id: string, organization_id: string, name: string}|null Gemeinde mit eigener Signatur, für ihr Logo (#812) */
    public ?array $signatureMunicipality = null;

    /** @return array{0: string, 1: string} Vorlage und Fassung */
    abstract protected function template(): array;

    /** @return array<string, string> eigene Werte der Platzhalter */
    abstract protected function templateValues(): array;

    /** Signatur der Schulverwaltung Primar der Gemeinde (nur Vorlagen mit Signatur «municipality»); Modell oder ID. */
    public function signedBy(SendingMunicipality|string|null $municipality): static
    {
        $signer = MailSignatures::signer($municipality, $this->template()[0]);
        $this->signatureText = $signer === null ? null : trim((string) $signer->mail_signature);
        $this->signatureMunicipality = $signer === null ? null : ['id' => $signer->id, 'organization_id' => $signer->organization_id, 'name' => $signer->name];

        return $this;
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: $this->rendered()['subject']);
    }

    public function content(): Content
    {
        $mail = $this->rendered();
        $signature = $this->signatureText !== null && $this->signatureMunicipality === null
            ? null   // vor #812 eingereiht: Signatur einer Gemeinde ohne Angabe welcher
            : DocumentLogo::forSignature($this->signatureMunicipality);

        return new Content(html: 'mail.custom-html', text: 'mail.custom-text', with: [
            'body' => $mail['body'],
            'blocks' => MailMarkup::blocks($mail['source'], $mail['values']),
            'title' => $mail['subject'],
            'school' => $mail['values']['schule'] ?? '',
            // ein Logo je Mail: mit Logo in der Signatur steht im Kopf der Name der Schule
            'logo' => $signature === null ? DocumentLogo::forMail() : null,
            'signature_logo' => $signature,
            'signature_name' => $this->signatureMunicipality['name'] ?? $mail['values']['schule'] ?? '',
        ]);
    }

    /**
     * Texte, die für diese eine Mail die gespeicherte Vorlage ersetzen (z. B. Dialog «Einladen» oder Betreff der KLP);
     * null bzw. ein leerer Teil = Vorlage. Pflicht-Platzhalter und Signatur gelten auch hier.
     *
     * @return array{subject: string|null, body: string|null}|null
     */
    protected function customTexts(): ?array
    {
        return null;
    }

    /** @return array{subject: string, body: string, source: string, values: array<string, string>} */
    protected function rendered(): array
    {
        [$key, $variant] = $this->template();
        $rendered = MailTemplates::render($key, $variant, $this->templateValues(), $this->signatureText);
        $custom = $this->customTexts();
        if ($custom === null) {
            return $rendered;
        }
        $values = MailTemplates::commonValues($this->signatureText) + $this->templateValues();
        $required = MailTemplateCatalog::get($key)['required'] ?? [];

        $source = trim((string) $custom['body']) !== '' ? MailTemplates::compose(self::unresolvedSignature((string) $custom['body'], $values['signatur']), $required) : $rendered['source'];

        $source = MailTemplates::withoutDoubleKind($source, $values);

        return [
            'subject' => trim((string) $custom['subject']) !== '' ? MailTemplates::renderSubject((string) $custom['subject'], $values) : $rendered['subject'],
            'body' => MailTemplates::text($source, $values),
            'source' => $source,
            'values' => $values,
        ];
    }

    /**
     * Der Dialog setzt die Signatur schon im Text ein. Ohne diesen Schritt gälte der Pflicht-Platzhalter als fehlend und die
     * Signatur stünde ein zweites Mal am Schluss.
     */
    private static function unresolvedSignature(string $body, string $signature): string
    {
        $body = str_replace(["\r\n", "\r"], "\n", $body);
        $signature = trim(str_replace(["\r\n", "\r"], "\n", $signature));
        $at = $signature === '' || str_contains($body, '{signatur}') ? false : strrpos($body, $signature);

        return $at === false ? $body : substr_replace($body, '{signatur}', $at, strlen($signature));
    }
}
