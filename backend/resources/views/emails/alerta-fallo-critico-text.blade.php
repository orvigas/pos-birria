ALERTA DE FALLO CRÍTICO — BIRRIERÍA EL MUÑECO POS
==================================================
Entorno:        {{ strtoupper($payload->entorno) }}
Origen:         {{ $payload->origen }}
Fecha y hora:   {{ $payload->ocurridoEn }}
Correlation ID: {{ $payload->correlationId }}
Ruta / Job:     {{ $payload->rutaOMetodo ?? 'N/A' }}
Usuario:        {{ $payload->usuarioResumen ?? 'No autenticado / Sistema' }}
Clase:          {{ $payload->clase }}
Ubicación:      {{ $payload->archivo }}:{{ $payload->linea }}

Mensaje:
{{ $payload->mensaje }}

@if ($payload->contextoSeguro !== [])
Contexto:
@foreach ($payload->contextoSeguro as $k => $v)
- {{ $k }}: {{ is_bool($v) ? ($v ? 'true' : 'false') : (string) ($v ?? 'null') }}
@endforeach
@endif

@if ($payload->stackFrames !== [])
Stack trace:
@foreach ($payload->stackFrames as $frame)
{{ $frame }}
@endforeach
@endif

Huella: {{ substr($payload->huella, 0, 16) }}
