@php
    $tanggal = fn ($v) => \Illuminate\Support\Carbon::parse($v, 'UTC')->setTimezone('Asia/Jakarta')->locale('id')->translatedFormat('j F Y');
    $periode = \Illuminate\Support\Carbon::parse($data->period)->locale('id')->translatedFormat('F Y');
    $rp = fn ($v) => 'Rp '.number_format((int) $v, 0, ',', '.');
    $sisa = max(0, (int) $data->invoice_amount - (int) $data->reduced - (int) $data->paid_before - (int) $data->amount);
@endphp
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="utf-8">
<style>
    @page { margin: 0; }
    body { margin: 0; font-family: DejaVu Sans, sans-serif; font-size: 10px; line-height: 1.5; color: #2f2a27; }
    .pita { height: 12px; background: #d9623b; }
    .isi { padding: 40px 48px; }
    table { width: 100%; border-collapse: collapse; }
    td, th { padding: 0; vertical-align: top; text-align: left; }
    .judul { font-size: 24px; font-weight: bold; }
    .nomor { font-weight: bold; color: #6f6762; }
    .kecil { font-size: 8px; letter-spacing: 1px; color: #a39a94; text-transform: uppercase; }
    .abu { color: #8a817b; }
    .kanan { text-align: right; }
    .nama { font-size: 11px; font-weight: bold; }
    .blok { margin-top: 30px; }
    .item th { padding: 8px 0; border-top: 1px solid #e8e3df; border-bottom: 1px solid #e8e3df; font-weight: normal; }
    .item td { padding: 12px 0; border-bottom: 1px solid #e8e3df; font-size: 11px; }
    .item .kanan { text-align: right; }
    .total td { padding: 5px 0; font-size: 11px; }
    .total .garis td { border-top: 1px solid #cfc8c3; font-weight: bold; }
</style>
</head>
<body>
<div class="pita"></div>
<div class="isi">
    <table>
        <tr>
            <td><div class="judul">KWITANSI</div><div class="nomor">{{ $number }}</div></td>
            <td><div class="kanan"><img width="54" height="54" alt="KosKu" src="data:image/jpeg;base64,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"></div></td>
        </tr>
    </table>

    <table class="blok">
        <tr>
            <td style="width:37%">
                <div class="kecil">Dibayar oleh</div>
                <div class="nama">{{ $data->resident }}</div>
                <div class="abu">Kamar {{ $data->room }}<br>{{ $data->resident_email }}<br>{{ $data->resident_phone }}</div>
            </td>
            <td style="width:37%">
                <div class="kecil">Diterima oleh</div>
                <div class="nama">{{ $data->kos }}</div>
                <div class="abu">{{ $data->address }}<br>{{ $data->city }}<br>{{ $data->receiver_email }}<br>{{ $data->receiver_phone }}</div>
            </td>
            <td class="kanan">
                <div class="kecil">Tanggal bayar</div>
                <div>{{ $tanggal($data->confirmed_at ?? $data->created_at) }}</div>
                <div class="kecil" style="margin-top:8px">Jatuh tempo</div>
                <div>{{ $tanggal($data->due_date) }}</div>
            </td>
        </tr>
    </table>

    <table class="item blok">
        <tr>
            <th class="kecil" style="width:52%">Deskripsi</th>
            <th class="kecil kanan">Jml</th>
            <th class="kecil kanan">Harga</th>
            <th class="kecil kanan">Total</th>
        </tr>
        <tr>
            <td>Sewa kamar {{ $data->room }}, {{ $periode }}</td>
            <td class="kanan abu">1</td>
            <td class="kanan abu">{{ $rp($data->invoice_amount) }}</td>
            <td class="kanan"><b>{{ $rp($data->invoice_amount) }}</b></td>
        </tr>
    </table>

    <table style="margin-top:10px">
        <tr>
            <td style="width:52%"></td>
            <td>
                <table class="total">
                    <tr><td class="abu">Subtotal</td><td class="kanan">{{ $rp($data->invoice_amount) }}</td></tr>
                    @if ($data->reduced > 0)
                    <tr><td class="abu">Potongan</td><td class="kanan">- {{ $rp($data->reduced) }}</td></tr>
                    @endif
                    @if ($data->paid_before > 0)
                    <tr><td class="abu">Dibayar sebelumnya</td><td class="kanan">- {{ $rp($data->paid_before) }}</td></tr>
                    @endif
                    <tr class="garis"><td>Dibayar</td><td class="kanan">{{ $rp($data->amount) }}</td></tr>
                    <tr><td class="abu">Sisa tagihan</td><td class="kanan">{{ $rp($sisa) }}</td></tr>
                </table>
            </td>
        </tr>
    </table>

    <div class="blok">
        <div class="kecil">Detail pembayaran</div>
        <div class="abu">
            Metode: {{ $data->method === 'cash' ? 'Tunai' : 'Transfer' }}<br>
            Status: {{ $sisa === 0 ? 'Lunas' : 'Dibayar sebagian' }}<br>
            Penerima: {{ $data->receiver ?? 'Pengelola kos' }}
        </div>
    </div>

    <div class="blok">
        <div class="kecil">Catatan</div>
        <div class="abu">Terima kasih atas pembayaranmu.</div>
    </div>
</div>
</body>
</html>
