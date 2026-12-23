{{-- Ảnh thật của xưởng (App\Support\Showroom::photos). Ô chưa có ảnh chỉ xuất hiện trên bản trình diễn. --}}
@if ($site['gallery'])
<section class="shots" id="hinh-anh" aria-labelledby="shots-title">
    <div class="shots-in">
        <div class="shots-head">
            <h2 id="shots-title">Hình ảnh tại xưởng</h2>
            <p>Khu làm việc, thợ và những chiếc xe đã qua tay {{ $garage['name'] }}.</p>
        </div>
        <ul class="shots-grid">
            @foreach ($site['gallery'] as $shot)
                <li>
                    <figure @class(['is-empty' => ! $shot['src']])>
                        @if ($shot['src'])
                            <img loading="lazy" src="{{ asset($shot['src']) }}" alt="{{ $shot['caption'] ?: 'Hình ảnh tại '.$garage['name'] }}">
                            @if ($shot['caption'])<figcaption>{{ $shot['caption'] }}</figcaption>@endif
                        @else
                            <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 8.5h3.6L9.2 6h5.6l1.6 2.5H20v10H4Z"/><circle cx="12" cy="13.2" r="3.2"/></svg>
                            <figcaption>{{ $shot['caption'] }}<small>Chỗ đặt ảnh thật của gara</small></figcaption>
                        @endif
                    </figure>
                </li>
            @endforeach
        </ul>
    </div>
</section>
@endif
