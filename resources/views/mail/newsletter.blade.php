@if ($compiledHtml)
{!! $compiledHtml !!}
@else
<!doctype html>
<html lang="es">
<head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"></head>
<body style="margin:0;background:#f5f5f4;color:#1c1917;font-family:Arial,sans-serif">
@if ($preheader)
<div style="display:none;max-height:0;overflow:hidden;opacity:0;color:transparent">{{ $preheader }}</div>
@endif
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="padding:24px 12px"><tr><td align="center">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:600px;background:#fff;border-top:5px solid #b91c1c"><tr><td style="padding:28px">
<p style="margin:0;color:#991b1b;font-size:12px;font-weight:bold">{{ $simulation ? 'SIMULACIÓN DE NEWSLETTER' : 'PRUEBA DE NEWSLETTER' }}</p>
@if ($contentBlocks)
@foreach ($contentBlocks as $block)
@switch ($block['type'])
@case('heading')
<h2 style="margin:20px 0 12px">{{ $block['text'] }}</h2>
@break
@case('paragraph')
<p style="line-height:1.6">{!! nl2br(e($block['text'])) !!}</p>
@break
@case('image')
<img src="{{ $block['src'] }}" alt="{{ $block['alt'] }}" width="544" style="display:block;width:100%;max-width:544px;height:auto" />
@break
@case('divider')
<hr style="border:0;border-top:1px solid #d6d3d1;margin:24px 0" />
@break
@case('spacer')
<div style="height:{{ $block['height'] }}px;line-height:{{ $block['height'] }}px">&nbsp;</div>
@break
@endswitch
@endforeach
@else
<h1 style="margin:16px 0">{{ $heading }}</h1>
<p style="line-height:1.6">{!! nl2br(e($body)) !!}</p>
@endif
@if ($link)
<p style="margin:24px 0"><a href="{{ $trackedLink['url'] ?? $link['url'] }}" style="display:inline-block;background:#b91c1c;color:#fff;padding:12px 16px;text-decoration:none;border-radius:4px">{{ $trackedLink['label'] ?? $link['label'] }}</a></p>
@endif
</td></tr></table>
</td></tr></table>
@if ($unsubscribeUrl)
<p style="margin:20px auto;max-width:600px;text-align:center;font-size:12px;color:#57534e"><a href="{{ $unsubscribeUrl }}">Cancelar suscripción</a></p>
@endif
@if ($preferencesUrl)
<p style="margin:12px auto;max-width:600px;text-align:center;font-size:12px;color:#57534e"><a href="{{ $preferencesUrl }}">Gestionar preferencias</a></p>
@endif
@if ($postalAddress)
<p style="margin:12px auto;max-width:600px;text-align:center;font-size:12px;color:#57534e">{{ $postalAddress }}</p>
@endif
@if ($trackingUrl)
<img src="{{ $trackingUrl }}" width="1" height="1" alt="" style="width:1px;height:1px;opacity:0" />
@endif
</body>
</html>
@endif
