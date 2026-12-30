@php
    $mt = fn (int $minor) => number_format($minor / 100, 2, ',', ' ').' MT';
    $when = $receipt->issued_at->timezone('Africa/Maputo')->format('d/m/Y H:i');
@endphp
<!DOCTYPE html>
<html lang="pt-MZ">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>Comprovativo {{ $receipt->number }}</title>
    <style>
        :root { --wine: #7a0f21; --ink: #1f1a1b; --muted: #6b6264; --line: #e7dfe0; }
        * { box-sizing: border-box; }
        body { margin: 0; background: #f4f1f1; color: var(--ink); font: 15px/1.5 system-ui, -apple-system, "Segoe UI", Roboto, sans-serif; }
        .sheet { max-width: 640px; margin: 24px auto; background: #fff; border-radius: 16px; overflow: hidden; box-shadow: 0 2px 12px rgba(0,0,0,.08); }
        header { background: var(--wine); color: #fff; padding: 24px 28px; }
        header h1 { margin: 0; font-size: 22px; letter-spacing: .06em; }
        header p { margin: 2px 0 0; opacity: .85; font-size: 13px; }
        .body { padding: 24px 28px 28px; }
        .badge { display: inline-block; background: #e8f5ec; color: #1b6b3a; font-weight: 600; border-radius: 999px; padding: 4px 12px; font-size: 13px; }
        h2 { margin: 18px 0 4px; font-size: 20px; }
        dl { display: grid; grid-template-columns: 150px 1fr; gap: 8px 12px; margin: 16px 0; }
        dt { color: var(--muted); }
        dd { margin: 0; font-weight: 600; word-break: break-word; }
        table { width: 100%; border-collapse: collapse; margin-top: 8px; }
        th, td { text-align: left; padding: 8px 0; border-bottom: 1px solid var(--line); font-size: 14px; }
        th:last-child, td:last-child { text-align: right; }
        .total { display: flex; justify-content: space-between; align-items: baseline; margin-top: 16px; padding-top: 14px; border-top: 2px solid var(--ink); font-size: 20px; font-weight: 700; }
        .note { margin-top: 20px; color: var(--muted); font-size: 12px; }
        .actions { text-align: center; padding: 0 0 24px; }
        button { background: var(--wine); color: #fff; border: 0; border-radius: 999px; padding: 12px 28px; font-size: 15px; font-weight: 600; cursor: pointer; }
        @media print { body { background: #fff; } .sheet { box-shadow: none; margin: 0; border-radius: 0; } .actions { display: none; } header { -webkit-print-color-adjust: exact; print-color-adjust: exact; } }
    </style>
</head>
<body>
<div class="sheet">
    <header>
        <h1>YAFIKA</h1>
        <p>Delivery Market · Comprovativo de pagamento</p>
    </header>
    <div class="body">
        <span class="badge">Pagamento confirmado</span>
        <h2>{{ $receipt->kindLabel() }}</h2>
        <p style="margin:0;color:var(--muted)">Comprovativo n.º <strong style="color:var(--ink)">{{ $receipt->number }}</strong> · {{ $when }}</p>

        <dl>
            <dt>Pedido</dt><dd>{{ $receipt->order_number }}</dd>
            <dt>Pago por</dt><dd>{{ $receipt->payer_name }}@if ($receipt->payer_phone) · {{ $receipt->payer_phone }}@endif</dd>
            <dt>Recebido por</dt><dd>{{ $receipt->payee_name }}@if ($receipt->payee_phone) · {{ $receipt->payee_phone }}@endif</dd>
            <dt>Forma de pagamento</dt><dd>{{ $receipt->methodLabel() }}</dd>
            @if ($receipt->reference)
                <dt>Referência M-Pesa</dt><dd>{{ $receipt->reference }}</dd>
            @endif
        </dl>

        <table>
            <thead><tr><th>Descrição</th><th>Qtd.</th><th>Valor</th></tr></thead>
            <tbody>
            @foreach ($receipt->lines ?? [] as $line)
                <tr>
                    <td>{{ $line['name'] }}</td>
                    <td>{{ $line['quantity'] }}</td>
                    <td>{{ $mt((int) $line['line_total_minor']) }}</td>
                </tr>
            @endforeach
            </tbody>
        </table>

        <div class="total"><span>Total pago</span><span>{{ $mt($receipt->amount_minor) }}</span></div>

        <p class="note">
            Este comprovativo regista um pagamento feito directamente a quem o recebeu. A Yafika Delivery Market
            intermedeia o pedido e não recebe este valor. Documento gerado automaticamente; o número identifica-o de forma única.
        </p>
    </div>
    <div class="actions"><button type="button" onclick="window.print()">Imprimir ou guardar em PDF</button></div>
</div>
</body>
</html>
