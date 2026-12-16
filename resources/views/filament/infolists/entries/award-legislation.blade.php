@php
    /** @var \App\Models\Award|null $award */
    $award = $getRecord();
@endphp

<x-legislation-document
    :pdf-url="$award?->legislationPdfUrl()"
    :official-url="$award?->legislation_url"
    :pdf-title="__('Award legislation PDF')"
/>
