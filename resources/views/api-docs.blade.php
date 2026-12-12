<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>App API - {{ config('app.name') }}</title>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/swagger-ui-dist@5.17.14/swagger-ui.css">
    <style>
        body { margin: 0; background: #fafafa; }
        .topbar { display: none; }
    </style>
</head>
<body>
    <div id="swagger-ui"></div>

    <script src="https://cdn.jsdelivr.net/npm/swagger-ui-dist@5.17.14/swagger-ui-bundle.js"></script>
    <script>
        window.ui = SwaggerUIBundle({
            url: @js(route('api-docs.spec')),
            dom_id: '#swagger-ui',
            deepLinking: true,
            persistAuthorization: true,   // keep the Bearer token across page reloads
            tryItOutEnabled: true,
            displayRequestDuration: true,
            docExpansion: 'list',
            requestInterceptor: (req) => {
                // The API expects these on every call (API.md §1)
                req.headers['Accept'] = 'application/json';
                req.headers['X-Device-Id'] = req.headers['X-Device-Id'] || 'swagger-ui';
                return req;
            },
        });
    </script>
</body>
</html>
