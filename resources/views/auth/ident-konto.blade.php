{{-- Hinweis vor dem Anlegen eines Kontos bei der ersten Anmeldung mit EduKSX-Ident (#432, Plan C2 N2). Bis zur Bestätigung ist
     nichts gespeichert. Die Adressen gehören eduksx/core (/anmelden/extern/konto). --}}
@php($nonce = \Illuminate\Support\Facades\Vite::cspNonce())
<!DOCTYPE html>
<html lang="de-CH">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <meta name="referrer" content="no-referrer">
    <title>Konto anlegen – EduKSX-Registry</title>
    <link rel="icon" href="/favicon.svg" type="image/svg+xml">
    <style @if($nonce) nonce="{{ $nonce }}" @endif>
        *{box-sizing:border-box}
        body{margin:0;min-height:100vh;display:grid;place-items:center;font:16px/1.5 system-ui,sans-serif;color:#1f2933;background:#fff}
        main{width:100%;max-width:28rem;padding:2rem 1.5rem}h1{font-size:1.6rem;margin:0 0 .5rem}p{margin:.5rem 0}
        label{display:block;margin:1rem 0 .25rem;font-weight:600}
        dt{font-weight:600;margin-top:.75rem}dd{margin:0;overflow-wrap:anywhere}h2{font-size:1.1rem;margin:1.5rem 0 .25rem}section{padding:1rem;border:1px solid #6b7785;border-radius:.375rem;margin:1rem 0}section h2{margin-top:0}
        button{width:100%;min-height:2.75rem;margin-top:1.5rem;font:inherit;font-weight:600;border:0;border-radius:.375rem;color:#fff;background:#0272ad;cursor:pointer}button.plain{color:inherit;background:transparent;border:1px solid #6b7785;margin-top:.75rem}
        a{color:#0272ad}:focus-visible{outline:3px solid #0272ad;outline-offset:2px}
        .hint{font-size:.9rem}.error{padding:.6rem .75rem;border-left:4px solid #b42318;color:#b42318}.other{margin-top:2rem}
        @media (prefers-color-scheme:dark){body{color:#f2f5f8;background:#151b24}a{color:#32b8f2}:focus-visible{outline-color:#32b8f2}.error{color:#ffb4ab;border-color:#ffb4ab}}
    </style>
</head>
<body>
<main>
    <h1>Konto anlegen</h1>
    <p>Sie sind bei EduKSX-Ident angemeldet, aber noch mit keinem Konto der Registry verknüpft. Bisher ist nichts gespeichert.</p>
    <section>
        <h2 id="existing">Haben Sie schon ein Konto in der Registry?</h2>
        <p>Dann legen Sie kein zweites an. Verknüpfen Sie Ihr bestehendes Konto mit E-Mail, Passwort und Code.</p>
        <form method="post" action="{{ $link }}">
            @csrf
            <button type="submit" class="plain" aria-describedby="existing">Bestehendes Konto verknüpfen</button>
        </form>
    </section>
    <h2>Neues Konto</h2>
    <p>Wenn Sie ein Konto anlegen, holt die Registry bei EduKSX-Ident einmal Ihren Namen und Ihre E-Mail-Adresse. Sie speichert beides,
        dazu die Kennung Ihres Kontos bei EduKSX-Ident, den Zeitpunkt der Verknüpfung und den Tag Ihrer letzten Anmeldung.</p>
    <dl>
        <dt>Wozu</dt>
        <dd>{{ $notice->purpose }}</dd>
        <dt>Wer die Angaben sieht</dt>
        <dd>{{ $notice->visibleTo }}</dd>
        <dt>Wie lange sie bleiben</dt>
        <dd>{{ $notice->retention }}</dd>
        <dt>Ihre Rechte</dt>
        <dd>{{ $notice->rights }}</dd>
        <dt>Berichtigung</dt>
        <dd>{{ $notice->correction }}</dd>
    </dl>
    <p><a href="{{ $notice->privacyUrl }}" target="_blank" rel="noopener noreferrer">Datenschutzhinweis der Schule (neues Fenster)</a></p>
    <p class="hint">Diese Seite gilt 10 Minuten.</p>
    <form method="post" action="{{ $action }}">
        @csrf
        <button type="submit">Neues Konto anlegen</button>
    </form>
    <form method="post" action="{{ $cancel }}">
        @csrf
        <button type="submit" class="plain">Abbrechen, nichts speichern</button>
    </form>
</main>
</body>
</html>
