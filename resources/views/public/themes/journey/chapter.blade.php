{{--
    Một hồi toàn màn hình. $ch: id, no, act, title, desc, scene, dark, focus (điểm nhìn 0–1 khi màn hình hẹp), bridge.
    Phần chữ thêm: extra-<cảnh>.blade.php; vật nổi trên cảnh: float-<cảnh>.blade.php (có thì nạp).
--}}
@php($hero = $ch['scene'] === 'dawn')
<section @class(['hv-ch', 'is-dark' => $ch['dark'] ?? false, 'hv-hero' => $hero, 'hv-ch-'.$ch['scene']]) id="{{ $ch['id'] }}" data-hv-chapter style="--focus: {{ $ch['focus'] }}" aria-labelledby="{{ $ch['id'] }}-title">
    @unless ($hero)
        @include('public.themes.journey.edge')
    @endunless
    <div class="hv-view">
        <div class="hv-stage" aria-hidden="true">@include('public.themes.journey.scenes.'.$ch['scene'])</div>
        <div class="hv-scrim"></div>
        <div class="hv-copy">
            <div class="hv-text">
                <p class="hv-eyebrow"><b>{{ $ch['no'] }}</b><i></i>{{ $ch['act'] }}</p>
                @if ($hero)
                    <h1 id="{{ $ch['id'] }}-title">{!! $ch['title'] !!}</h1>
                @else
                    <h2 id="{{ $ch['id'] }}-title">{!! $ch['title'] !!}</h2>
                @endif
                <p class="hv-desc">{{ $ch['desc'] }}</p>
                @includeIf('public.themes.journey.extra-'.$ch['scene'])
            </div>
        </div>
        @includeIf('public.themes.journey.float-'.$ch['scene'])
        <p class="hv-bridge">{{ $ch['bridge'] }}</p>
    </div>
</section>
