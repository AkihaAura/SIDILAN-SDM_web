<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>Login - SIDILAN-SDM</title>
</head>
<body>
    <h1>SIDILAN-SDM — Login Terpadu</h1>

    @if ($errors->any())
        <div role="alert">
            <ul>
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    @if (session('status'))
        <p>{{ session('status') }}</p>
    @endif

    <form method="POST" action="{{ route('login') }}">
        @csrf

        <div>
            <label for="login">Email atau NIP</label><br>
            <input id="login" type="text" name="login" value="{{ old('login') }}" required autofocus>
        </div>

        <br>

        <div>
            <label for="password">Password</label><br>
            <input id="password" type="password" name="password" required>
        </div>

        <br>

        <div>
            <label>
                <input type="checkbox" name="remember"> Ingat saya
            </label>
        </div>

        <br>

        <button type="submit">Masuk</button>
    </form>
</body>
</html>
