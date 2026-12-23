{{-- Ảnh mặt tiền thật của gara, như tấm ảnh ghim lên tranh. --}}
@if ($site['own_photo'])
    <figure class="hv-front"><img src="{{ asset($site['hero']) }}" alt="{{ $site['hero_alt'] }}" width="640" height="420"></figure>
@endif
