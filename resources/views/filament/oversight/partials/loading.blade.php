<div class="ov" aria-busy="true">
    <span class="sr-only">Loading</span>
    <p class="ov-sub">Loading the latest from every church…</p>
    <div class="ov-stats">
        @foreach (range(1, 4) as $i)<div class="ov-card ov-stat"><div class="ov-skel" style="height:.9rem;width:60%"></div><div class="ov-skel" style="height:2rem;width:40%;margin-top:.75rem"></div><div class="ov-skel" style="height:6px;margin-top:.9rem"></div></div>@endforeach
    </div>
    <div class="ov-card" style="padding:1.25rem;display:flex;flex-direction:column;gap:.9rem">
        @foreach (range(1, 6) as $i)<div class="ov-skel" style="height:1.75rem"></div>@endforeach
    </div>
</div>
