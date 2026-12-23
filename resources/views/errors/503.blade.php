@extends('errors::minimal')

{{-- Meldung der Registry (z. B. Zugriff lässt sich nicht festhalten, Auflage 1359), sonst allgemein (Wartung) --}}
@section('title', 'Zurzeit nicht möglich')
@section('code', '503')
@section('message', in_array($exception->getMessage(), ['', 'Service Unavailable'], true) ? 'Die Registry ist zurzeit nicht erreichbar. Bitte später erneut versuchen.' : $exception->getMessage())
