<x-app-layout title="Settings">
    <p class="bas-meta mb-6">Logged in as <strong>{{ $user->email }}</strong></p>

    <h1 class="bas-h1">Your Anthropic API key</h1>
    <p class="bas-lede">
        Ibid runs on Claude. Every reader gets some free use to try it out; after that, add your own Anthropic API key and chats are billed to your own Anthropic account.
    </p>

    <p class="bas-meta mb-4">New chats use {{ \App\Bas\Tutor::modelLabel() }} unless you pick another model when you start one. Each chat keeps the model it started with.</p>
    <ul class="bas-meta mb-4" style="list-style: none; padding: 0;">
        @foreach (\App\Bas\Tutor::models() as $id => $m)
            <li><strong>{{ $m['label'] }}</strong>: usually {{ \App\Bas\Amount::about($m['question_estimate']) }} a question</li>
        @endforeach
        <li>The first question about a whole book costs more, since Ibid reads all of it; follow-up questions within the hour cost much less, and so does asking about only a part. You see the size and the likely cost before you send.</li>
        <li>Costs are in euros, converted at a fixed rate. Anthropic bills API keys in dollars.</li>
    </ul>

    @include('partials.credit', ['user' => $user])

    @if (session('status'))
        <div class="rp-flash mb-6">{{ session('status') }}</div>
    @endif

    @if ($user->hasApiKey())
        <div class="bas-reading mb-6 flex items-center justify-between gap-4">
            <div>
                <div class="bas-who">Saved key</div>
                <code>{{ $user->maskedApiKey() }}</code>
            </div>
            <form method="POST" action="{{ route('settings.api-key.destroy') }}" onsubmit="return confirm('Remove your API key?')">
                @csrf
                @method('DELETE')
                <button type="submit" class="bas-link">Remove</button>
            </form>
        </div>
    @endif

    <form method="POST" action="{{ route('settings.api-key.update') }}" class="space-y-3"
        x-data="{ busy: false }" @submit="busy = true">
        @csrf
        @method('PUT')
        <label for="anthropic_api_key" class="bas-who">{{ $user->hasApiKey() ? 'Replace with a new key' : 'API key' }}</label>
        <input id="anthropic_api_key" name="anthropic_api_key" type="password" class="rp-input" required
            placeholder="sk-ant-..." autocomplete="off" spellcheck="false" @unless ($user->hasApiKey()) autofocus @endunless>
        @error('anthropic_api_key')
            <p class="rp-error">{{ $message }}</p>
        @enderror
        <div class="flex items-center justify-end">
            <button type="submit" class="rp-btn rp-btn-solid" x-bind:disabled="busy">
                <span x-show="!busy">Check and save</span>
                <span x-show="busy" x-cloak>Checking with Anthropic…</span>
            </button>
        </div>
    </form>

    <div class="bas-prose mt-10" style="font-size: 15px; color: var(--ink-soft);">
        <p class="mb-3"><strong>Getting a key.</strong> Sign in at <a href="https://console.anthropic.com/settings/keys" target="_blank" rel="noopener">console.anthropic.com</a>, open Settings → API keys and click Create key. The API is billed separately from a Claude subscription, so add some credit under Billing too.</p>
        <p><strong>How it's kept.</strong> The key is checked with Anthropic before saving, stored encrypted, never shown again in full, and only used to run your own chats. You can remove it at any time.</p>
    </div>

    <h2 class="bas-h1 mt-12" style="font-size: 22px;">Your data</h2>
    <p class="bas-lede">See the <a href="{{ route('privacy') }}">privacy page</a> for what Ibid stores and where it goes.</p>

    <div class="bas-reading mb-6 flex items-center justify-between gap-4">
        <div>
            <div class="bas-who">Download your chats</div>
            <div class="bas-meta">All your chats, with every question, answer and quotation.</div>
        </div>
        <div class="flex gap-2">
            <a class="rp-btn" href="{{ route('account.export', 'md') }}">Markdown</a>
            <a class="rp-btn" href="{{ route('account.export', 'json') }}">JSON</a>
        </div>
    </div>

    <form method="POST" action="{{ route('account.destroy') }}" class="bas-reading space-y-3" x-data="{ open: {{ $errors->has('confirm') ? 'true' : 'false' }} }">
        @csrf
        @method('DELETE')
        <div class="flex items-center justify-between gap-4">
            <div>
                <div class="bas-who">Delete your account</div>
                <div class="bas-meta">Deletes your account, all your chats and your saved API key. This can't be undone.</div>
            </div>
            <button type="button" class="rp-btn" x-show="!open" @click="open = true">Delete…</button>
        </div>
        <div x-show="open" x-cloak class="space-y-3">
            <label for="confirm" class="bas-meta">Type your email address, <strong>{{ $user->email }}</strong>, to confirm. You may want to download your chats first.</label>
            <input id="confirm" name="confirm" type="text" class="rp-input" autocomplete="off" spellcheck="false">
            @error('confirm')
                <p class="rp-error">{{ $message }}</p>
            @enderror
            <div class="flex justify-end gap-3">
                <button type="button" class="bas-link" @click="open = false">Cancel</button>
                <button type="submit" class="rp-btn rp-btn-danger">Delete my account</button>
            </div>
        </div>
    </form>
</x-app-layout>
