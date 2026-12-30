<div style="background:#f4f3ef;padding:24px;font-family:Arial,sans-serif;color:#2f2a27">
    <div style="max-width:520px;margin:0 auto;background:#fff;border-radius:16px;overflow:hidden">
        <div style="background:#d9623b;color:#fff;padding:18px 24px;font-size:20px;font-weight:bold">KosKu</div>
        <div style="padding:24px;font-size:14px;line-height:1.6">
            <h1 style="font-size:18px;margin:0 0 12px">{{ $judul }}</h1>
            <p>Halo {{ $nama }},</p>
            <p>{{ $isi }} ({{ $kos }})</p>
            <p>Kalau sudah membayar, abaikan email ini.</p>
            <p style="margin-top:20px"><a href="{{ url('/dashboard') }}" style="background:#d9623b;color:#fff;text-decoration:none;padding:10px 20px;border-radius:999px">Buka KosKu</a></p>
        </div>
    </div>
</div>
