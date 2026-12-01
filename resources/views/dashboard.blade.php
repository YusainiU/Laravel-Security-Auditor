<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Security Auditor</title>
    @livewireStyles
    <style>
        body { font-family: system-ui, sans-serif; background: #f1f5f9; color: #172033; margin: 0; }
        main { max-width: 1000px; margin: 3rem auto; padding: 1.5rem; }
        .lsa-dashboard { background: white; border: 1px solid #cbd5e1; border-radius: 12px; padding: 1.5rem; }
        .lsa-actions { display: flex; flex-wrap: wrap; gap: .75rem; }
        button { background: #1e40af; color: white; border: 0; padding: .75rem 1rem; border-radius: 6px; cursor: pointer; }
        button:disabled { opacity: .5; cursor: wait; }
        .lsa-result { border-top: 1px solid #cbd5e1; margin-top: 1.5rem; }
        pre { white-space: pre-wrap; overflow-wrap: anywhere; background: #f1f5f9; padding: 1rem; }
    </style>
</head>
<body>
    <main><x-security-auditor::dashboard /></main>
    @livewireScripts
</body>
</html>
