<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ config('app.name', 'BStore') }} — API</title>
    <style>
        body {
            font-family: ui-sans-serif, system-ui, sans-serif;
            background: #0b0b13;
            color: #ededef;
            min-height: 100vh;
            display: grid;
            place-items: center;
            margin: 0;
        }

        .card {
            max-width: 34rem;
            padding: 2.5rem 2rem;
            border: 1px solid #1f1f2f;
            border-radius: 1rem;
            background: #12121d;
        }

        h1 {
            margin: 0 0 .5rem;
            font-size: 1.6rem;
            letter-spacing: -.02em;
        }

        p {
            margin: .5rem 0;
            color: #b8b8c6;
            font-size: .95rem;
            line-height: 1.6;
        }

        code {
            background: #1c1c2a;
            padding: .1rem .4rem;
            border-radius: .3rem;
            color: #f6d78a;
        }

        a {
            color: #8ab4ff;
            text-decoration: none;
        }

        a:hover {
            text-decoration: underline;
        }

        .links {
            margin-top: 1.2rem;
            display: flex;
            gap: 1rem;
            font-size: .9rem;
        }

        footer {
            margin-top: 2rem;
            font-size: .75rem;
            color: #6a6a7a;
        }
    </style>
</head>

<body>
    <div class="card">
        <h1>{{ config('app.name', 'BStore') }} API</h1>
        <p>The REST API is live. The React storefront runs on its own origin (default <code>http://localhost:5173</code>).</p>
        <p>Base path: <code>/api/v1</code>. Public endpoints include <code>/categories</code>, <code>/products</code> and <code>/cart</code>. The admin panel is served from <code>/admin</code> on this host.</p>
        <div class="links">
            <a href="{{ url('/admin') }}">Admin panel</a>
            <a href="{{ url('/api/v1/categories') }}">Ping API</a>
        </div>
        <footer>&copy; {{ date('Y') }} {{ config('app.name', 'BStore') }}. Licensed under the MIT License.</footer>
    </div>
</body>

</html>