{{-- An own ad as an email sponsored card: always labeled "Sponsored", its links nofollow sponsored. --}}
@php($href = $links->to($ad->url, 'ad:'.$ad->houseAdId, $ad->houseAdId))
<tr><td style="padding:16px 20px 0;background:{{ $background ?? '#ffffff' }};">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="border:1px solid #e6efef;border-radius:8px;background:#ffffff;">
@if ($ad->imageUrl !== null)
<tr><td><a href="{{ $href }}" rel="nofollow sponsored noopener"><img src="{{ $ad->imageUrl }}" width="558" alt="" style="display:block;width:100%;height:auto;border-radius:8px 8px 0 0;"></a></td></tr>
@endif
<tr><td style="padding:10px 12px;font-size:14px;">
<div style="font-size:11px;font-weight:700;letter-spacing:.08em;text-transform:uppercase;color:#557079;">Sponsored</div>
<div style="font-size:16px;font-weight:700;margin:2px 0;">{{ $ad->headline }}</div>
{{ $ad->body }}<br>
<a href="{{ $href }}" rel="nofollow sponsored noopener" style="display:inline-block;margin-top:8px;background:#0a6f73;color:#ffffff;font-weight:600;font-size:14px;border-radius:6px;padding:8px 14px;text-decoration:none;">{{ $ad->buttonLabel }}</a>
</td></tr>
</table>
</td></tr>
