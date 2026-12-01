{{ $simulation ? 'SIMULACIÓN DE NEWSLETTER' : 'PRUEBA DE NEWSLETTER' }}

@if ($plainText)
@if ($preheader)
{{ $preheader }}
@endif

{{ $plainText }}

@if ($unsubscribeUrl)
Cancelar suscripción: {{ $unsubscribeUrl }}
@endif
@if ($preferencesUrl)
Gestionar preferencias: {{ $preferencesUrl }}
@endif
@if ($postalAddress)
{{ $postalAddress }}
@endif
@else
@if ($preheader)
{{ $preheader }}

@endif
@if ($contentBlocks)
@foreach ($contentBlocks as $block)
@switch ($block['type'])
@case('heading')
{{ $block['text'] }}
@break
@case('paragraph')
{{ $block['text'] }}
@break
@case('image')
{{ $block['alt'] }} · {{ $block['src'] }}
@break
@case('divider')
----------------------------------------
@break
@case('spacer')

@break
@endswitch
@endforeach
@else
{{ $heading }}

{{ $body }}
@endif

@if ($link)
{{ $link['label'] }} · {{ $trackedLink['url'] ?? $link['url'] }}
@endif

@if ($unsubscribeUrl)
Cancelar suscripción: {{ $unsubscribeUrl }}
@endif

@if ($preferencesUrl)
Gestionar preferencias: {{ $preferencesUrl }}
@endif

@if ($postalAddress)
{{ $postalAddress }}
@endif
@endif
