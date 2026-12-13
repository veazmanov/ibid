<x-app-layout title="Privacy">
    <h1 class="bas-h1">Privacy</h1>
    <p class="bas-lede">Ibid is a small, personally run project. This page explains, plainly, what data it keeps, why, where it goes, and what your rights are, including under the EU General Data Protection Regulation (GDPR). Last updated {{ \Illuminate\Support\Carbon::parse('2026-12-13')->format('j F Y') }}.</p>

    <div class="bas-prose bas-about">
        <h2 class="bas-h2">Who runs Ibid</h2>
        <p>Ibid is a personal project run by <a href="https://azmanov.net">Victor Azmanov</a>, in the Netherlands. For anything about your data, write to <a href="mailto:{{ config('bas.contact_email') }}">{{ config('bas.contact_email') }}</a>.</p>

        <h2 class="bas-h2">What is stored</h2>
        <ul>
            <li><strong>Your email address</strong>, to send you login links, and when you first confirmed it. When you ask to join, your address and the time you asked are kept (and sent by email to Victor) so he can approve the request. If a request is declined, the address is kept so the same request isn't sent again; write to ask for it to be removed.</li>
            <li><strong>Your chats</strong>: every question Ibid asked, your answers and questions, and Ibid's replies, so you can come back to them. If you add a file with instructions or context to a chat, it is stored with that chat and deleted with it.</li>
            <li><strong>Usage</strong>: what each reply cost, and how much of your free credit you have used.</li>
            <li><strong>Your Anthropic API key</strong>, if you add one, stored encrypted and only used for your own chats.</li>
            <li><strong>Login sessions</strong>: while you are logged in, your IP address and browser name are stored with your session. Each time you log in with a link, the time is recorded. Victor can see a list of recent logins, and gets an email with your address and the time.</li>
        </ul>
        <p>Victor can technically read the stored chats; they are only looked at to fix problems.</p>

        <h2 class="bas-h2">Why</h2>
        <ul>
            <li><strong>To provide the service.</strong> Your email address, chats and usage are processed because they are needed to run the reading partner you signed up for (Article 6(1)(b) GDPR, performance of a contract).</li>
            <li><strong>To keep it secure.</strong> IP addresses, session data and rate limits on login links are processed under legitimate interest (Article 6(1)(f) GDPR): preventing spam, abuse and unauthorised access. They are not used for tracking or profiling.</li>
        </ul>

        <h2 class="bas-h2">Who else sees it</h2>
        <ul>
            <li><strong>Anthropic.</strong> To write each reply, Ibid sends the text of the reading, your chat so far and any file you added to it to Anthropic's Claude API. Your email address is not sent. Anthropic handles this data under its own <a href="https://www.anthropic.com/legal/commercial-terms">commercial terms</a> and <a href="https://www.anthropic.com/legal/privacy">privacy policy</a>.</li>
            <li><strong>Hosting.</strong> Ibid runs on a server rented from Hetzner in Nuremberg, Germany. The database and everything stored live on that server, not with a third-party cloud database.</li>
            <li><strong>Sending emails.</strong> Login links, and the emails to Victor mentioned above, are sent via Fastmail, an independent email provider, which processes your email address only to deliver them. Ibid uses Fastmail's European data region, so the primary copy of this mail data is stored in Amsterdam, though, per Fastmail's own disclosures, backups and some account metadata are also replicated to their US locations. This is governed by Fastmail's <a href="https://www.fastmail.com/policies/dpa/">Data Processing Agreement</a>.</li>
            <li><strong>Fonts.</strong> Typefaces load from Bunny Fonts, an EU-based font service that doesn't log or track visitors (unlike Google Fonts' standard embed).</li>
        </ul>
        <p>No advertising, no analytics, no trackers. Ibid only uses the cookies needed to keep you logged in and to protect forms, which is why there is no cookie banner. Your light or dark mode choice stays in your own browser.</p>

        <h2 class="bas-h2">How long it is kept</h2>
        <ul>
            <li>Your account and chats are kept until you delete them. You can delete a single chat, or your whole account, at any time.</li>
            <li>When you delete your account, everything above is deleted, except one thing: the amount of free credit you had already used is kept under a scrambled code made from your email address (a keyed hash, from which the address can't be read back). It only stops the free credit from starting again if the same address signs up again.</li>
            <li>The web server keeps access logs (IP address, time and page) to run and protect the site, and error logs are kept for 14 days.</li>
        </ul>

        <h2 class="bas-h2">Your rights</h2>
        <p>You can download all your chats (Markdown or JSON) and delete your account in <a href="{{ route('settings') }}">Settings</a>. You can also write to <a href="mailto:{{ config('bas.contact_email') }}">{{ config('bas.contact_email') }}</a> to ask what is stored about you, to correct it, or to object to how it is used. If you are not satisfied, you can complain to the Dutch Data Protection Authority, the Autoriteit Persoonsgegevens (<a href="https://www.autoriteitpersoonsgegevens.nl">autoriteitpersoonsgegevens.nl</a>).</p>
    </div>
</x-app-layout>
