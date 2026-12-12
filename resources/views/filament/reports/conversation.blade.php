{{-- The report's conversation, read-only. Member content is escaped; media links go to the staff route. --}}
@php
    /** @var \Illuminate\Database\Eloquent\Collection<int, \App\Models\Message> $messages */
@endphp

<div style="display: flex; flex-direction: column; gap: 0.75rem;">
    @forelse ($messages as $message)
        <div>
            <div style="font-size: 0.875rem; opacity: 0.7;">
                <strong>{{ $message->sender->name }}</strong>
                · {{ $message->created_at->format('j M Y, H:i') }}
            </div>

            @switch($message->type)
                @case(\App\Enums\MessageType::Image)
                    <a href="{{ route('filament.admin.messages.media', $message) }}" target="_blank" rel="noopener">
                        <img
                            src="{{ route('filament.admin.messages.media', $message) }}"
                            alt="Image from {{ $message->sender->name }}"
                            loading="lazy"
                            style="max-width: 12rem; max-height: 12rem; border-radius: 0.5rem;"
                        >
                    </a>
                    @break

                @case(\App\Enums\MessageType::Voice)
                    <a href="{{ route('filament.admin.messages.media', $message) }}" target="_blank" rel="noopener" style="text-decoration: underline;">
                        Voice note ({{ sprintf('%d:%02d', intdiv($message->duration, 60), $message->duration % 60) }})
                    </a>
                    @break

                @default
                    <div style="white-space: pre-wrap; overflow-wrap: anywhere;">{{ $message->body }}</div>
            @endswitch
        </div>
    @empty
        <p style="font-size: 0.875rem; opacity: 0.7;">These members have no messages.</p>
    @endforelse
</div>
