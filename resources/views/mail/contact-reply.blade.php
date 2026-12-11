{{-- Réponse à un message de contact : le texte de l'administrateur, puis le message d'origine cité. --}}
<x-mail::message>
@foreach ($paragraphs as $paragraph)
{!! implode("  \n", array_map('e', $paragraph)) !!}

@endforeach
---

{{ $quoteIntro }}

@foreach ($quoted as $line)
> {{ $line }}  
@endforeach
</x-mail::message>
