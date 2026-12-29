<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Masuk | Bisa Ngopi</title>
    <style>
        @font-face{font-family:Poppins;src:url('/fonts/Poppins-Regular.ttf')}@font-face{font-family:Poppins;src:url('/fonts/Poppins-SemiBold.ttf');font-weight:600}
        *{box-sizing:border-box}body{display:grid;min-height:100vh;margin:0;place-items:center;background:radial-gradient(circle at 15% 10%,#e1eee8,transparent 34%),#f3f6f4;color:#1b2822;font-family:Poppins,Arial,sans-serif}
        .login{display:grid;width:min(920px,calc(100% - 32px));min-height:530px;grid-template-columns:1fr 1fr;overflow:hidden;border:1px solid #e8eeea;border-radius:22px;background:#fff;box-shadow:0 28px 80px #17372b17}
        .visual{position:relative;display:flex;flex-direction:column;justify-content:space-between;padding:34px;color:#fff;background:linear-gradient(180deg,#0e2f26a8,#0e2f26d9),url('/img-background/kopi.jpg') center/cover}
        .brand{display:flex;align-items:center;gap:10px;font-size:15px;font-weight:600}.brand-mark{display:grid;width:36px;height:36px;place-items:center;border-radius:12px;background:#258a70}
        .visual-copy h1{max-width:370px;margin:0;font-size:31px;line-height:1.3;letter-spacing:-.05em}.visual-copy p{max-width:340px;color:#e0e9e4;font-size:11px;line-height:1.8}
        .visual small{color:#d8e5de;font-size:9px}.form-side{display:flex;align-items:center;padding:48px}.form-wrap{width:100%;max-width:350px;margin:auto}.form-wrap .eyebrow{color:#258a70;font-size:9px;font-weight:600;letter-spacing:.13em}.form-wrap h2{margin:8px 0 6px;font-size:24px;letter-spacing:-.04em}.form-wrap .sub{margin:0 0 26px;color:#89938e;font-size:10px}
        label{display:block;margin:15px 0 6px;color:#4e5a54;font-size:10px;font-weight:600}input{width:100%;height:43px;padding:0 12px;border:1px solid #e4eae6;border-radius:9px;outline:0;font:inherit;font-size:11px}input:focus{border-color:#9acdbd;box-shadow:0 0 0 3px #238d7414}
        button{width:100%;height:43px;margin-top:22px;border:0;border-radius:9px;color:#fff;background:#238d74;font:inherit;font-size:11px;font-weight:600;cursor:pointer}button:hover{background:#17735e}
        .error{margin:12px 0;padding:10px;border:1px solid #f0d7cf;border-radius:8px;color:#945540;background:#fff7f4;font-size:10px}.hint{margin-top:20px;color:#9da6a1;font-size:9px;text-align:center}
        @media(max-width:650px){.login{max-width:430px;min-height:unset;grid-template-columns:1fr}.visual{min-height:190px;padding:22px}.visual-copy h1{font-size:22px}.visual-copy p{margin-bottom:0}.visual small{display:none}.form-side{padding:28px 24px 30px}}
    </style>
</head>
<body>
    <main class="login">
        <section class="visual">
            <div class="brand"><span class="brand-mark">☕</span> Bisa Ngopi</div>
            <div class="visual-copy"><h1>Semua operasional toko, dalam satu tempat.</h1><p>Kelola pesanan dan layanan pelanggan dengan lebih cepat.</p></div>
            <small>Point of Sale · Manajemen Toko</small>
        </section>
        <section class="form-side">
            <form class="form-wrap" method="post" action="{{ route('login') }}">
                @csrf
                <span class="eyebrow">SELAMAT DATANG KEMBALI</span>
                <h2>Masuk ke akun</h2>
                <p class="sub">Gunakan username atau email yang terdaftar.</p>
                @if ($errors->any())<div class="error">{{ $errors->first() }}</div>@endif
                <label for="login">Username atau email</label>
                <input id="login" name="login" value="{{ old('login') }}" autocomplete="username" required autofocus>
                <label for="password">Password</label>
                <input id="password" type="password" name="password" autocomplete="current-password" required>
                <button type="submit">Masuk</button>
                <p class="hint">Akses akun Anda dilindungi dan dicatat.</p>
            </form>
        </section>
    </main>
</body>
</html>
