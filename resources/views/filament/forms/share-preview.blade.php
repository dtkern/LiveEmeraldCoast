{{-- The share card as Facebook and X show it, from the SEO form state (SeoFieldset::previewData). Inline styles: the panel's stylesheet has no classes for this view. --}}
@php($image = 'display:block;width:100%;aspect-ratio:1.91/1;object-fit:cover;background:#eef2f4;')
@php($empty = 'display:flex;align-items:center;justify-content:center;width:100%;aspect-ratio:1.91/1;background:#eef2f4;color:#557079;font-size:12px;')
<div style="display:grid;gap:24px;grid-template-columns:repeat(auto-fit,minmax(260px,1fr));">
    <div>
        <p style="margin:0 0 6px;font-size:13px;font-weight:600;">Facebook</p>
        <div style="overflow:hidden;border:1px solid #dfe5e8;border-radius:8px;background:#fff;color:#0c2d3a;">
            @if ($preview['image_url'])
                <img src="{{ $preview['image_url'] }}" alt="" style="{{ $image }}">
            @else
                <div style="{{ $empty }}">Default share image</div>
            @endif
            <div style="padding:8px 12px;background:#f2f4f5;border-top:1px solid #dfe5e8;">
                <p style="margin:0;font-size:11px;text-transform:uppercase;color:#557079;">{{ $preview['host'] }}</p>
                <p style="margin:2px 0 0;font-weight:700;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;">{{ $preview['title'] }}</p>
                <p style="margin:2px 0 0;font-size:13px;color:#41606a;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;">{{ $preview['description'] }}</p>
            </div>
        </div>
    </div>
    <div>
        <p style="margin:0 0 6px;font-size:13px;font-weight:600;">X</p>
        <div style="overflow:hidden;border:1px solid #dfe5e8;border-radius:16px;background:#fff;color:#0c2d3a;">
            @if ($preview['image_url'])
                <img src="{{ $preview['image_url'] }}" alt="" style="{{ $image }}">
            @else
                <div style="{{ $empty }}">Default share image</div>
            @endif
            <div style="padding:8px 12px;">
                <p style="margin:0;font-size:14px;font-weight:700;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;">{{ $preview['title'] }}</p>
                <p style="margin:2px 0 0;font-size:12px;color:#557079;">From {{ $preview['host'] }}</p>
            </div>
        </div>
    </div>
</div>
