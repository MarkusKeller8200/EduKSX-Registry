{{-- HTML-Fassung der Mails (#579): nur Inline-Stile, keine Farben (helle und dunkle Darstellung), nichts wird nachgeladen.
     Alles ist maskiert; Links stammen nur aus MailMarkup (vom System gesetzte Platzhalter). --}}
<!DOCTYPE html>
<html lang="de-CH">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="color-scheme" content="light dark">
<meta name="supported-color-schemes" content="light dark">
<title>{{ $title }}</title>
</head>
<body style="margin:0;padding:16px;font-family:Arial,Helvetica,sans-serif;font-size:15px;line-height:1.5;">
<div style="max-width:600px;overflow-wrap:anywhere;">
@if ($logo)
{{-- heller Grund, damit ein dunkles Logo auch im dunklen Modus lesbar ist; das Bild reist als Anhang (CID) mit --}}
<p style="margin:0 0 24px 0;"><span style="display:inline-block;background-color:#ffffff;padding:6px;border-radius:4px;"><img src="{{ $message->embedData($logo['bytes'], $logo['mime'] === 'image/png' ? 'logo.png' : 'logo.jpg', $logo['mime']) }}" alt="{{ $school }}" width="{{ $logo['display_width'] }}" height="{{ $logo['display_height'] }}" style="display:block;border:0;"></span></p>
@else
<p style="margin:0 0 24px 0;font-weight:bold;">{{ $school }}</p>
@endif
@foreach ($blocks as $index => $block)
@php
    $item = $block['type'] === \App\Mail\Templates\MailMarkup::ITEM;
    $tag = $item ? 'li' : 'p';
    $content = '';
    foreach ($block['runs'] as $run) {
        $piece = $run['link'] !== null ? '<a href="'.e($run['link']).'">'.e($run['text']).'</a>' : nl2br(e($run['text']), false);
        $content .= $run['bold'] ? '<strong>'.$piece.'</strong>' : $piece;
    }
@endphp
@if ($item && ($blocks[$index - 1]['type'] ?? '') !== $block['type'])
<ul style="margin:0 0 16px 0;padding-left:20px;">
@endif
<{{ $tag }} style="margin:0 0 {{ $item ? '4px' : '16px' }} 0;">{!! $content !!}</{{ $tag }}>
@if ($item && ($blocks[$index + 1]['type'] ?? '') !== $block['type'])
</ul>
@endif
@endforeach
@if ($signature_logo)
{{-- Logo unter der Signatur (#812) --}}
<p style="margin:0 0 16px 0;"><span style="display:inline-block;background-color:#ffffff;padding:6px;border-radius:4px;"><img src="{{ $message->embedData($signature_logo['bytes'], $signature_logo['mime'] === 'image/png' ? 'signatur.png' : 'signatur.jpg', $signature_logo['mime']) }}" alt="{{ $signature_name }}" width="{{ $signature_logo['display_width'] }}" height="{{ $signature_logo['display_height'] }}" style="display:block;border:0;"></span></p>
@endif
</div>
</body>
</html>
