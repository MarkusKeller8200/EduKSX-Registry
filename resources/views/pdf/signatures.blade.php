{{-- Unterschriftsfelder an festen Positionen (App\Transition\Form\FormPdf::*_SIGNATURES, mm ab Seitenrand) --}}
<div class="sigpage">
    @foreach ($signatures as $key => $field)
        <div class="sigbox" data-signature="{{ $key }}" style="left: {{ $field['x'] - $marginLeft }}mm; top: {{ $field['y'] - $marginTop }}mm; width: {{ $field['width'] }}mm; height: {{ $field['height'] }}mm;">
            <span class="siglabel">{{ $field['label'] }} – Datum und Unterschrift</span>
        </div>
    @endforeach
</div>
