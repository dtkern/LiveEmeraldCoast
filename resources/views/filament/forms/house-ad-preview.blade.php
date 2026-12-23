{{-- The card as visitors see it: the site's own partial with the site's stylesheet, in a frame so the panel's styles stay apart. --}}
@if ($preview)
    @php($document = '<!DOCTYPE html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">'
        .app(\Illuminate\Foundation\Vite::class)(['resources/css/site.css'])->toHtml()
        .'<base target="_blank"><style>[data-sponsored-card]{margin-top:0!important}</style></head><body style="margin:0">'
        .view('site.partials.sponsored-card', ['ad' => $preview['ad'], 'variant' => 'band', 'imageUrl' => $preview['image_url']])->render()
        .'</body></html>')
    <iframe title="Preview of the card" srcdoc="{{ $document }}" sandbox="allow-popups" style="display:block;width:100%;height:680px;border:1px solid #dfe5e8;border-radius:8px;background:#fff;"></iframe>
@else
    <div style="border:1px dashed #c9d3d6;border-radius:8px;padding:16px;font-size:14px;color:#557079;">
        Add a photo, a headline and a button label to see the card.
    </div>
@endif
