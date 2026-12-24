{{-- The issue as the chosen reader gets it: the signed preview page in a frame, reloaded whenever the areas or the saved notes change. --}}
@if ($url)
    <iframe title="Preview of the issue" src="{{ $url }}" sandbox="allow-popups allow-popups-to-escape-sandbox" style="display:block;width:100%;height:900px;border:1px solid #dfe5e8;border-radius:8px;background:#eef7f6;"></iframe>
@else
    <div style="border:1px dashed #c9d3d6;border-radius:8px;padding:16px;font-size:14px;color:#557079;">
        Choose a home area to see the issue.
    </div>
@endif
