<div class="lsa-dashboard">
    <h1>Security Auditor</h1>
    <p>Read-only dependency audits. PHP runtime CVE verification is not yet available.</p>
    <div class="lsa-actions">
        @foreach (['all' => 'Run all audits', 'composer' => 'Audit Composer', 'npm' => 'Audit NPM', 'php' => 'Inspect PHP'] as $key => $label)
            <button type="button" wire:click="audit('{{ $key }}')" wire:loading.attr="disabled">{{ $label }}</button>
        @endforeach
    </div>
    <p wire:loading role="status">Audit running. Please wait…</p>
    @error('audit') <p role="alert">{{ $message }}</p> @enderror
    @foreach ($results as $name => $result)
        <section class="lsa-result">
            <h2>{{ strtoupper($name) }} — {{ $result['status'] }}</h2>
            @forelse ($result['findings'] as $package => $finding)
                <details>
                    <summary>{{ is_string($package) ? $package : 'Details' }}</summary>
                    <pre>{{ is_string($finding) ? $finding : json_encode($finding, JSON_PRETTY_PRINT | JSON_INVALID_UTF8_SUBSTITUTE) }}</pre>
                </details>
            @empty
                <p>No findings returned.</p>
            @endforelse
        </section>
    @endforeach
</div>
