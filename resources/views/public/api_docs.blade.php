<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>UVCHM Campus API v1 — Public Documentation</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/swagger-ui/5.17.14/swagger-ui.min.css">
    <style>
        body { margin: 0; background: #f8fafc; font-family: system-ui, -apple-system, sans-serif; }
        .topbar-custom {
            background: #0f172a;
            color: #f8fafc;
            padding: 14px 24px;
            display: flex;
            align-items: center;
            justify-content: space-between;
            flex-wrap: wrap;
            gap: 12px;
        }
        .topbar-custom h1 { margin: 0; font-size: 1.125rem; font-weight: 600; }
        .topbar-custom .actions { display: flex; gap: 10px; align-items: center; font-size: 0.875rem; }
        .topbar-custom a {
            color: #e2e8f0;
            text-decoration: none;
            border: 1px solid #334155;
            padding: 6px 12px;
            border-radius: 6px;
        }
        .topbar-custom a:hover { background: #1e293b; color: #fff; }
        #swagger-ui { max-width: 1400px; margin: 0 auto; padding: 16px; }
        .swagger-ui .topbar { display: none; }
    </style>
</head>
<body>
    <header class="topbar-custom">
        <h1>UVCHM Campus API v1 Documentation</h1>
        <div class="actions">
            <span>Envelope: <code>{success, data, error, meta}</code></span>
            <a href="{{ route('public.api-docs.json') }}" target="_blank" rel="noopener">OpenAPI JSON</a>
        </div>
    </header>

    <div id="swagger-ui"></div>

    <script src="https://cdnjs.cloudflare.com/ajax/libs/swagger-ui/5.17.14/swagger-ui-bundle.min.js"></script>
    <script>
        window.onload = function () {
            SwaggerUIBundle({
                url: "{{ route('public.api-docs.json') }}",
                dom_id: '#swagger-ui',
                deepLinking: true,
                docExpansion: 'none',
                filter: true,
                persistAuthorization: true,
                displayRequestDuration: true,
                presets: [
                    SwaggerUIBundle.presets.apis,
                    SwaggerUIBundle.SwaggerUIStandalonePreset
                ],
                layout: 'BaseLayout'
            });
        };
    </script>
</body>
</html>
