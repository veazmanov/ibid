<x-app-layout title="About">
    <h1 class="bas-h1">How Ibid works</h1>
    <p class="bas-lede">Ibid, the HPS Chatbot, is a close-reading partner for History and Philosophy of Science. You chat with it about a text, and it answers from that text and sends you back to the page.</p>

    <div class="bas-prose bas-about">
        <h2 class="bas-h2">Two ways in</h2>
        <ul>
            <li><strong>Start a chat</strong>: type a question, and attach a reading with the paperclip when you want Ibid to answer from a text. Without a reading, Ibid answers questions of fact only from the Wikipedia articles it looks up, linked under the answer; what a particular text says it leaves until you attach the text.</li>
            <li><strong>Browse literature</strong>: the collections you have access to, week by week, with every reading's reference in APA 7 or Chicago 17 (your choice, per collection). Open a reading to chat about it, find a passage, or take a quiz.</li>
        </ul>

        <h2 class="bas-h2">What it reads</h2>
        <p>Ibid works from plain-text transcriptions, page by page, with the page numbers as printed in the source. When you chat about a reading, the whole transcription goes to the model together with your conversation so far, so it answers from the text in front of it rather than from memory. There are three kinds of text:</p>
        <ul>
            <li><strong>Course collections</strong>: the required readings of HPS courses, open to the people Victor has added.</li>
            <li><strong>Public domain</strong>: open-access texts from <a href="https://sources.vjbe.net">Plain Old Text</a>, free for everyone signed in, starting with Hume's <em>Enquiry</em> (cited by Selby-Bigge's paragraph numbers) and <em>Dialogues</em>.</li>
            <li><strong>Your own texts</strong>: a reading that isn't here can be added from the paperclip ("Add your own text"). Upload your full transcription as a .txt file, up to 1 MB, up to 20 texts. If it has no page markers, Ibid helps you split it into pages: at page breaks, at printed page numbers, or by numbering the paragraphs. Your texts are private to you; nobody else can open them, Victor included.</li>
        </ul>
        <p>Would you like a reading added to a collection? Write to <a href="mailto:{{ config('bas.contact_email') }}">{{ config('bas.contact_email') }}</a> and we might be able to make it happen.</p>
        <p><strong>Ibid is made for close reading.</strong> In a chat it has the reading you attached, plus up to five more you add with the paperclip, and nothing else: not the rest of the course, not the secondary literature. So it can tell you what an author says, where, and how the argument hangs together, but it can't reliably place a text in a wider debate. Questions like that are for you, your seminar and your tutors. Ibid doesn't answer from memory. When the text doesn't settle a question, it says so. If an encyclopedia can settle it (a person, an institution, an event, a term), Ibid looks it up on <a href="https://en.wikipedia.org">Wikipedia</a> and adds what the article says in a separate box, "Beyond the text", with the article linked so you can check it. If neither the text nor Wikipedia settles it, Ibid says so and leaves it to you, your seminar and the secondary literature. Wikipedia is run by the non-profit Wikimedia Foundation on donations, and its API is free; Ibid identifies itself when it asks and keeps each article for a week, so it asks rarely.</p>
        <p>Ibid runs on Claude models made by Anthropic. When you start a chat you pick the model: <a href="https://www.anthropic.com/claude-sonnet-5-5">Claude Sonnet 5.5</a> (the default) or <a href="https://www.anthropic.com/claude-opus-5-5">Claude Opus 5.5</a>, Anthropic's most capable model, at about twice the price per chat. Ibid tells it to stick to the text and to back everything it says with quotations from it.</p>
        <p><strong>These models are closed source, commercial and proprietary.</strong> Anthropic doesn't publish their weights, size, architecture or what they were trained on, and every reply is a paid call to Anthropic's servers. Ibid's own code is open (see below), but the models that do the reading are not. If Ibid proves useful, Victor plans to add API access to Chinese (or European) open-weight models as an alternative.</p>

        <h2 class="bas-h2">What you can do with a reading</h2>
        <ul>
            <li><strong>Ask a question</strong>: Ibid answers from the text, with page references. With several readings attached, it names whose words it quotes.</li>
            <li><strong>Find a passage</strong>: a small model picks out the passages that bear on what you typed, word for word with their pages, and says nothing else.</li>
            <li><strong>Quiz (factual)</strong>: questions on what the author means by their key words and distinctions, one term at a time, until the text's key terms are covered.</li>
            <li><strong>Quiz (conceptual)</strong>: questions that walk through what the author is doing, step by step, until you reach the author's conclusion.</li>
            <li>In the quizzes you answer in your own words, and Ibid assesses each answer as right, partly right or not quite. You can stop at any time. At the end you get a score and the pages worth rereading.</li>
        </ul>
        <p>Find and the quizzes appear once a chat has a reading. Your chats are listed in the sidebar, and each reading's page lists your chats on it, with chats that attached it under "Mentioned in". Every send button shows how many input tokens it will use, and any chat can be exported as text.</p>
        <p><strong>Transcription errors.</strong> When Ibid notices a typo or a garbled passage in a text it reads, it lists it under the answer, after checking it really is in the text. In your own text you can fix it yourself; in a library text, "Report this" sends it to Victor.</p>

        <h2 class="bas-h2">Everything is quoted and checked</h2>
        <p>Every explanation comes with block quotations from the reading, with the key words highlighted (the highlighting is always Ibid's, not the author's). Before you see a quotation, Ibid checks it word for word against the transcription. If it is on a different page than claimed, the page is corrected; if it can't be found at all, it is marked in red as "not found in text".</p>
        <p>Ibid can still be wrong, and transcriptions of scanned books can contain small errors. Treat it as a study partner, not an authority, and read the page.</p>

        <h2 class="bas-h2">What it costs</h2>
        <p>Everyone gets ${{ number_format(config('bas.anthropic.free_credit_usd'), 2) }} of free use. After that, add your own Anthropic API key in Settings, and your chats are billed to your own Anthropic account. Rather not deal with API keys? Write to <a href="mailto:{{ config('bas.contact_email') }}">{{ config('bas.contact_email') }}</a> and we'll work something out. The ring at the top of the page shows how much of your free use is left. Your key is stored encrypted and only used for your own chats. Your chats are saved so you can come back to them; you can delete any of them, download them all, or delete your account in Settings. The <a href="{{ route('privacy') }}">privacy page</a> says what is stored and where it goes.</p>

        <h2 class="bas-h2" id="footprint">What a reply takes in a data centre</h2>
        <p>Under each reply, a quiet line shows how many tokens Ibid wrote and a rough estimate of the energy it took. Open it to see the breakdown. <strong>Output</strong> is everything the model wrote, including its <em>thinking</em>: reasoning it does before replying, which you don't see but which is computed and billed like the rest. The reply itself comes back as structured data (quotes, page labels, highlights), so even the visible part is a little longer than the text on screen. <strong>Input</strong> is what the model read: the whole reading is sent with every question, but after the first it is mostly re-read from a cache, which takes far less work.</p>
        <p>No AI company publishes energy figures per token for its models, so the energy is an estimate, good to an order of magnitude. We take about 0.0005 Wh per output token, the middle of published estimates for large models, which run from about 0.0001 to 0.002 Wh (<a href="https://arxiv.org/abs/2603.06630">arXiv 2603.06630</a>). Reading tokens takes less work than writing them; we weigh each kind by its list price relative to output (new input a fifth, a cache read a hundredth). CO₂ uses the Dutch grid’s 2025 average, about 0.26 kg per kWh (<a href="https://www.electricitymaps.com/grid-in-review-2025/the-netherlands">Electricity Maps</a>); the servers’ own grid is unknown, so this shows what the same electricity would emit here. Cooling water uses Google's published figure of 0.26 mL per 0.24 Wh Gemini prompt (<a href="https://arxiv.org/abs/2508.15734">Google, 2025</a>). For scale: a typical short chatbot answer is put at about 0.3 Wh, a long reasoning answer at a few Wh, and a phone charge is about 15 Wh.</p>
        <h2 class="bas-h2">Open source</h2>
        <p>Ibid was built with <a href="https://claude.com/claude-code">Claude Code</a>. The code is open source at <a href="https://github.com/veazmanov/ibid">github.com/veazmanov/ibid</a>. The transcriptions are not, since the readings are copyrighted. Comments or questions: <a href="mailto:{{ config('bas.contact_email') }}">{{ config('bas.contact_email') }}</a>.</p>
    </div>
</x-app-layout>
