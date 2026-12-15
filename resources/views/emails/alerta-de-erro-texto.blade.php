{!! $erro->nivel !!} em {!! $erro->ambiente !!} — {!! $erro->quando !!}

{!! $erro->mensagem !!}

@if ($erro->classeDaExcecao)
Exceção: {!! $erro->classeDaExcecao !!}
Onde: {!! $erro->local !!}
@endif
@if ($erro->requisicao)
Requisição: {!! $erro->requisicao !!}
@endif
@if ($erro->host)
Host: {!! $erro->host !!}
@endif
@if ($erro->repeticoesAnteriores > 0)

Este erro se repetiu {{ $erro->repeticoesAnteriores }} {{ $erro->repeticoesAnteriores === 1 ? 'vez' : 'vezes' }} desde o último aviso, sem email.
@endif
@if ($erro->contexto !== [])

Contexto:
{!! json_encode($erro->contexto, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PARTIAL_OUTPUT_ON_ERROR) !!}
@endif
@if ($erro->trace)

Trace:
{!! $erro->trace !!}
@endif

---
Repetições deste mesmo erro nos próximos {{ $erro->intervaloEmMinutos }} minutos não geram email; o log completo fica em storage/logs no servidor.
