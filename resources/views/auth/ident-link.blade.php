{{-- Einmalige Bestätigung nach der ersten Anmeldung mit EduKSX-Ident (#430): bestehendes Konto verknüpfen. Eigenständig
     ohne Vite wie die Fehlerseiten; die Adresse der Seite gehört eduksx/core (/anmelden/extern/verknuepfen). --}}
@php($nonce = \Illuminate\Support\Facades\Vite::cspNonce())
<!DOCTYPE html>
<html lang="de-CH">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <meta name="referrer" content="no-referrer">
    <title>Konto verknüpfen – EduKSX-Registry</title>
    <link rel="icon" href="/favicon.svg" type="image/svg+xml">
    <style @if($nonce) nonce="{{ $nonce }}" @endif>
        *{box-sizing:border-box}
        body{margin:0;min-height:100vh;display:grid;place-items:center;font:16px/1.5 system-ui,sans-serif;color:#1f2933;background:#fff}
        main{width:100%;max-width:28rem;padding:2rem 1.5rem}h1{font-size:1.6rem;margin:0 0 .5rem}p{margin:.5rem 0}
        label{display:block;margin:1rem 0 .25rem;font-weight:600}
        input{width:100%;font:inherit;padding:.6rem .75rem;border:1px solid #6b7785;border-radius:.375rem;color:inherit;background:transparent}
        button{width:100%;min-height:2.75rem;margin-top:1.5rem;font:inherit;font-weight:600;border:0;border-radius:.375rem;color:#fff;background:#0272ad;cursor:pointer}
        button.second{margin-top:.5rem;border:1px solid #0272ad;color:#0272ad;background:transparent}h2{font-size:1.15rem;margin:0}
        .code{margin-top:2rem;padding:1rem;border:1px solid #6b7785;border-radius:.375rem}.value{font:600 1.5rem/1.4 ui-monospace,monospace;letter-spacing:.05em}
        a{color:#0272ad}:focus-visible{outline:3px solid #0272ad;outline-offset:2px}
        .hint{font-size:.9rem}.error{padding:.6rem .75rem;border-left:4px solid #b42318;color:#b42318}.other{margin-top:2rem}
        @media (prefers-color-scheme:dark){body{color:#f2f5f8;background:#151b24}a{color:#32b8f2}button.second{color:#32b8f2;border-color:#32b8f2}:focus-visible{outline-color:#32b8f2}.error{color:#ffb4ab;border-color:#ffb4ab}}
    </style>
</head>
<body>
<main>
    <h1>Konto verknüpfen</h1>
    <p>Sie sind bei EduKSX-Ident angemeldet, aber noch mit keinem Konto der Registry verknüpft. Bestätigen Sie einmal Ihr
        bestehendes Konto. @if(\App\Access\Ident\IdentRoles::enabled())Danach melden Sie sich immer bei EduKSX-Ident an.@else Danach melden Sie sich bei EduKSX-Ident an und geben hier nur noch den Code ein.@endif</p>
    @if(\App\Access\Ident\IdentRoles::enabled())
        <p>Ihre Rechte kommen danach aus EduKSX-Ident. Bisherige Funktionen in der Registry ruhen; mit E-Mail und Passwort
            angemeldet haben Sie keine Rechte mehr.</p>
    @endif
    <p><strong>Fahren Sie nur fort, wenn Sie sich eben selbst bei EduKSX-Ident angemeldet haben.</strong> Sonst wählen Sie
        unten «Abbrechen» und melden sich mit Ihrem eigenen Konto an.</p>
    <form method="post" action="{{ $action }}">
        @csrf
        @if($errors->any())
            <p id="login-error" class="error" role="alert">{{ $errors->first() }}</p>
        @endif
        <label for="login">E-Mail</label>
        <input id="login" name="login" type="email" autocomplete="username" maxlength="255" required autofocus value="{{ old('login') }}" @if($errors->any()) aria-invalid="true" aria-describedby="login-error" @endif>
        <label for="password">Passwort</label>
        <input id="password" name="password" type="password" autocomplete="current-password" maxlength="1000" required @if($errors->any()) aria-invalid="true" aria-describedby="login-error" @endif>
        <label for="code">Code aus der Authenticator-App</label>
        <input id="code" name="code" type="text" autocomplete="one-time-code" maxlength="20" required aria-describedby="code-hint">
        <p id="code-hint" class="hint">Noch keine Authenticator-App eingerichtet? Melden Sie sich zuerst einmal mit E-Mail und
            Passwort an.</p>
        <button type="submit">Verknüpfen und anmelden</button>
    </form>
    @if(($requestCode ?? null) !== null)
        <section class="code" role="status" aria-labelledby="request-title">
            <h2 id="request-title">Code für die Administration</h2>
            <p class="value">{{ $requestCode }}</p>
            <p>Nennen Sie ihn der Administration der Registry, am besten persönlich oder am Telefon. Er gilt höchstens 7 Tage und
                steht nur jetzt hier. Nach dem Entscheid erhalten Sie eine Mitteilung und melden sich nochmals an. Zuständig:
                {{ \App\Support\RegistrySettings::contact() }}</p>
        </section>
    @elseif(($request ?? null) !== null)
        <form method="post" action="{{ $request }}" class="other">
            @csrf
            <p id="request-hint">Hat die Administration Ihre Verknüpfung gelöst, und ist das bisherige Konto falsch oder nicht mehr
                nutzbar? Dann fordern Sie einen Code für die Administration an. Dafür speichern wir höchstens 7 Tage Prüfwerte
                Ihrer Anmeldung und des Codes, keinen Namen und keine Adresse.</p>
            <button type="submit" class="second" aria-describedby="request-hint">Code anfordern</button>
        </form>
    @endif
    @if(\App\Access\Ident\IdentNewAccounts::enabled())
        <p class="other">Noch kein Konto? Hier ist keines entstanden. Bitte wenden Sie sich an:
            {{ \App\Support\RegistrySettings::contact() }}. Konten der Schulverwaltung einer Primarschulgemeinde verknüpfen Sie hier
            ebenso.</p>
    @else
    <p class="other">Noch kein Konto? Über EduKSX-Ident entsteht zurzeit kein neues Konto. Konten
        legt die Administration der Schule an. Konten der Schulverwaltung einer Primarschulgemeinde verknüpfen Sie hier ebenso.</p>
    @endif
    <p><a href="{{ route('ident.abort') }}">Abbrechen und bei EduKSX-Ident abmelden</a></p>
</main>
</body>
</html>
