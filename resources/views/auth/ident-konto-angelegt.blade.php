{{-- Nach dem Anlegen: gespeicherte Angaben, aus dem Konto gelesen (#432, Plan C2 N2) --}}
@php($nonce = \Illuminate\Support\Facades\Vite::cspNonce())
<!DOCTYPE html>
<html lang="de-CH">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <meta name="referrer" content="no-referrer">
    <title>Konto angelegt – EduKSX-Registry</title>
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
    <h1>Ihr Konto ist angelegt</h1>
    <p>Diese Angaben hat die Registry gespeichert:</p>
    <dl>
        <dt>Name</dt>
        <dd>{{ $profile['name'] ?? 'keine Angabe' }}</dd>
        <dt>E-Mail</dt>
        <dd>{{ $profile['email'] ?? 'keine Angabe' }}</dd>
    </dl>
    <h2>Stimmt etwas nicht?</h2>
    <p>{{ $correction }}</p>
    <p>Sie melden sich immer über EduKSX-Ident an. Ein eigenes Passwort hat das Konto nicht.</p>
    <p><a href="{{ $continue }}">Weiter zur Registry</a></p>
</main>
</body>
</html>
