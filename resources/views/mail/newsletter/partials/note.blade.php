{{-- An owner note ("From the editor"): purified HTML, its links through the click counter, with an optional photo. --}}
<tr><td style="padding:16px 20px 0;background:{{ $background ?? '#ffffff' }};">
<div style="background:#eef7f6;border-left:3px solid #13a89e;border-radius:4px;padding:10px 12px;font-size:14px;">
@if (! empty($image))
<img src="{{ $image }}" width="530" alt="" style="display:block;width:100%;height:auto;border-radius:4px;margin-bottom:8px;">
@endif
{!! \App\Services\Newsletter\NoteLinks::track($html, $links) !!}
<div style="font-size:12px;color:#557079;margin-top:4px;">From the editor</div>
</div>
</td></tr>
