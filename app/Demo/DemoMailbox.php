<?php

namespace App\Demo;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\Email;
use Symfony\Component\Mime\Part\DataPart;

/**
 * Demo-Postfach (#162, Entscheid 5; #240): Im Demo-Modus verlässt keine Mail den Server. Jede Mail wird als Datei im
 * Postfach der Spielwiese des Besuchs abgelegt (`storage/demo/sandboxes/<schlüssel>/mail`) und auf der Seite
 * «Demo-Postfach» gezeigt; andere Besuche sehen sie nicht. Gelöscht mit der Spielwiese (nach 4 Stunden ohne Nutzung bzw.
 * um Mitternacht). Ohne aktive Spielwiese (z. B. im Scheduler) wird eine Mail verworfen, nie versendet.
 */
final class DemoMailbox
{
    /** Höchstens so viele Mails je Spielwiese; ältere fallen weg (Schutz vor Missbrauch). */
    public const LIMIT = 200;

    /** Höchstens so viel Platz für alle Mails einer Spielwiese (Auflage 827); ältere fallen weg. */
    public const TOTAL_MAX_BYTES = 20 * 1024 * 1024;

    /** Anhänge über dieser Grösse werden nur mit Namen gezeigt. */
    public const ATTACHMENT_MAX_BYTES = 5 * 1024 * 1024;

    /** Postfach der aktiven Spielwiese; null ohne Spielwiese. */
    public static function directory(): ?string
    {
        $id = DemoSandbox::current();

        return $id !== null ? DemoSandbox::mailDirectory($id) : null;
    }

    public static function store(Email $message): void
    {
        $directory = self::directory();
        if ($directory === null) {
            return;
        }
        File::ensureDirectoryExists($directory, 0750);
        $id = (string) Str::uuid();
        $attachments = [];
        foreach ($message->getAttachments() as $index => $part) {
            $body = $part->getBody();
            $size = strlen($body);
            $attachments[] = [
                'index' => $index,
                'name' => self::filename($part, $index),
                'type' => $part->getMediaType().'/'.$part->getMediaSubtype(),
                'size' => $size,
                'content' => $size <= self::ATTACHMENT_MAX_BYTES ? base64_encode($body) : null,
            ];
        }
        $mail = [
            'id' => $id,
            'at' => Carbon::now()->toIso8601String(),
            'from' => self::addresses($message->getFrom()),
            'to' => self::addresses($message->getTo()),
            'cc' => self::addresses($message->getCc()),
            'subject' => (string) $message->getSubject(),
            'text' => self::body($message->getTextBody()),
            'html' => self::body($message->getHtmlBody()),
            'attachments' => $attachments,
        ];
        $name = Carbon::now()->format('YmdHisu').'-'.$id.'.json';
        File::put($directory.'/'.$name, (string) json_encode($mail, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));
        self::prune();
    }

    /**
     * Neueste zuerst, ohne Inhalt.
     *
     * @return list<array{id: string, at: string, to: list<string>, subject: string, attachments: int}>
     */
    public static function all(): array
    {
        $list = [];
        foreach (array_reverse(self::files()) as $file) {
            $mail = self::read($file);
            if ($mail === null) {
                continue;
            }
            $list[] = [
                'id' => $mail['id'],
                'at' => $mail['at'],
                'to' => $mail['to'],
                'subject' => $mail['subject'],
                'attachments' => count($mail['attachments']),
            ];
        }

        return $list;
    }

    public static function count(): int
    {
        return count(self::files());
    }

    /** @return array<string, mixed>|null */
    public static function find(string $id): ?array
    {
        if (! Str::isUuid($id)) {
            return null;
        }
        foreach (self::files() as $file) {
            if (str_ends_with($file, '-'.$id.'.json')) {
                return self::read($file);
            }
        }

        return null;
    }

    /** Postfach der aktiven Spielwiese leeren. */
    public static function clear(): void
    {
        $directory = self::directory();
        if ($directory !== null) {
            File::cleanDirectory($directory);
        }
    }

    /** @return list<string> Dateien, älteste zuerst */
    private static function files(): array
    {
        $directory = self::directory();
        $files = $directory !== null ? (glob($directory.'/*.json') ?: []) : [];
        sort($files);

        return $files;
    }

    /** Älteste Mails löschen, bis Anzahl und Gesamtgrösse unter den Grenzen liegen. */
    private static function prune(): void
    {
        $files = self::files();
        $sizes = array_map(fn (string $f): int => (int) @filesize($f), $files);
        $total = array_sum($sizes);
        $count = count($files);
        foreach ($files as $i => $file) {
            if ($count <= self::LIMIT && $total <= self::TOTAL_MAX_BYTES) {
                break;
            }
            File::delete($file);
            $count--;
            $total -= $sizes[$i];
        }
    }

    /** @return array<string, mixed>|null */
    private static function read(string $file): ?array
    {
        $data = json_decode((string) File::get($file), true);

        return is_array($data) && isset($data['id'], $data['subject']) ? $data : null;
    }

    /**
     * @param  array<Address>  $addresses
     * @return list<string>
     */
    private static function addresses(array $addresses): array
    {
        return array_values(array_map(fn (Address $a): string => $a->toString(), $addresses));
    }

    private static function body(mixed $body): ?string
    {
        if (is_resource($body)) {
            $body = stream_get_contents($body);
        }

        return is_string($body) && $body !== '' ? $body : null;
    }

    private static function filename(DataPart $part, int $index): string
    {
        $name = $part->getFilename();

        return is_string($name) && $name !== '' ? Str::limit(basename($name), 120, '') : 'anhang-'.($index + 1);
    }
}
