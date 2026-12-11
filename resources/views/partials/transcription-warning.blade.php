{{-- Every transcription is a plain-text copy made from a scan or PDF, so it can carry errors. --}}
<p class="bas-warning {{ $class ?? 'mb-6' }}" role="note"><strong>Transcriptions may contain errors.</strong> {{ $own ?? false
    ? 'This plain-text copy may have slips from the scan or conversion (misread letters, lost italics, footnotes out of place), and Ibid quotes it as it stands. Use “Fix the text” to correct it.'
    : 'Ibid reads a plain-text copy made from a scan or PDF, which may have slips (misread letters, lost italics, footnotes out of place), and quotes it as it stands. Check a quotation against the original before you cite it, and use “Report this” under an answer to flag an error.' }}</p>
