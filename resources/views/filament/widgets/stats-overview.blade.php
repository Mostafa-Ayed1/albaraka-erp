<x-filament-widgets::widget>
    <style>
        .brk-dash-cards-grid {
            display: grid;
            grid-template-columns: repeat(4, minmax(0, 1fr));
            gap: 1.15rem;
        }
        @media (max-width: 1280px) {
            .brk-dash-cards-grid {
                grid-template-columns: repeat(2, minmax(0, 1fr));
            }
        }
        @media (max-width: 640px) {
            .brk-dash-cards-grid {
                grid-template-columns: repeat(1, minmax(0, 1fr));
            }
        }
        .brk-dash-card {
            position: relative;
            overflow: hidden;
            border-radius: 1.125rem;
            padding: 1.35rem 1.45rem;
            min-height: 146px;
            color: #ffffff;
            display: flex;
            flex-direction: column;
            justify-content: space-between;
            box-shadow: 0 12px 24px -10px rgba(15, 23, 42, 0.38);
            transition: transform 0.16s ease, box-shadow 0.16s ease;
        }
        .brk-dash-card:hover {
            transform: translateY(-2px);
            box-shadow: 0 16px 28px -10px rgba(15, 23, 42, 0.48);
        }
        .brk-dash-card-title {
            font-size: 1.06rem;
            font-weight: 800;
            color: #ffffff;
            position: relative;
            z-index: 1;
        }
        .brk-dash-card-value {
            margin-top: 0.7rem;
            font-size: 2rem;
            font-weight: 900;
            line-height: 1.15;
            letter-spacing: -0.02em;
            color: #ffffff;
            text-align: left;
            position: relative;
            z-index: 1;
        }
        .brk-dash-card-sub {
            margin-top: 0.65rem;
            font-size: 0.88rem;
            font-weight: 700;
            color: rgba(255, 255, 255, 0.94);
            line-height: 1.45;
            position: relative;
            z-index: 1;
        }
        .brk-dash-card-wave {
            position: absolute;
            inset-inline-start: 0;
            inset-inline-end: 0;
            bottom: 0;
            width: 100%;
            height: 46px;
            pointer-events: none;
            opacity: 0.22;
        }
    </style>

    <div class="brk-dash-cards-grid">
        @foreach($cards as $card)
            <div class="brk-dash-card" style="background: {{ $card['gradient'] }};">
                <div class="brk-dash-card-title">{{ $card['title'] }}</div>

                <div class="brk-dash-card-value">
                    {{ $card['value'] }}
                </div>

                @if(filled($card['subtitle']))
                    <div class="brk-dash-card-sub">{{ $card['subtitle'] }}</div>
                @endif

                <svg class="brk-dash-card-wave" viewBox="0 0 300 48" preserveAspectRatio="none" aria-hidden="true">
                    <path d="M0 32 Q 40 18, 80 28 T 160 22 T 240 28 T 300 18 L 300 48 L 0 48 Z" fill="#ffffff" />
                </svg>
            </div>
        @endforeach
    </div>
</x-filament-widgets::widget>
