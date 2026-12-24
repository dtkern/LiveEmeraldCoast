{{-- An issue's numbers once it went out: counts per delivery and the most clicked links. --}}
@if ($stats)
    <dl style="display:grid;grid-template-columns:repeat(auto-fit,minmax(120px,1fr));gap:12px;">
        @foreach ([
            'Sent' => $stats->sent,
            'Delivered' => $stats->delivered,
            'Opened (approximate)' => '~'.$stats->opened,
            'Clicked' => $stats->clicked,
            'Unsubscribed' => $stats->unsubscribed,
            'Bounced' => $stats->bounced,
            'Marked as spam' => $stats->complained,
        ] as $label => $value)
            <div style="border:1px solid #e6efef;border-radius:8px;padding:10px;">
                <dt style="font-size:12px;color:#557079;">{{ $label }}</dt>
                <dd style="font-size:20px;font-weight:700;">{{ $value }}</dd>
            </div>
        @endforeach
    </dl>
    <h3 style="margin-top:16px;font-weight:700;">Top links</h3>
    @if ($stats->topLinks === [])
        <p style="font-size:14px;color:#557079;">No clicks yet.</p>
    @else
        <table style="width:100%;font-size:14px;margin-top:6px;">
            <thead><tr><th style="text-align:left;">Link</th><th style="text-align:right;">Clicks</th></tr></thead>
            <tbody>
                @foreach ($stats->topLinks as $link)
                    <tr><td style="padding:4px 0;"><a href="{{ $link['url'] }}" target="_blank" rel="noopener" style="text-decoration:underline;">{{ $link['url'] }}</a> <span style="color:#557079;">({{ $link['key'] }})</span></td><td style="text-align:right;">{{ $link['clicks'] }}</td></tr>
                @endforeach
            </tbody>
        </table>
    @endif
@endif
