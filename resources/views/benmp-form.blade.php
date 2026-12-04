@php
    // Deterministic bokeh, like the relaunch flyer (same seed as Poimen's BENMP forms).
    $seed = 7;
    $rnd = function () use (&$seed) { $seed = ($seed * 16807) % 2147483647; return $seed / 2147483647; };
    $colours = ['246,181,25', '230,140,40', '170,90,160', '120,80,190', '255,210,120', '90,70,170'];
    $dots = [];
    for ($i = 0; $i < 34; $i++) {
        $size = 20 + $rnd() * 90;
        $colour = $colours[(int) floor($rnd() * count($colours))];
        $alpha = 0.06 + $rnd() * 0.2;
        $dots[] = sprintf(
            'width:%1$.1fpx;height:%1$.1fpx;left:%2$.2f%%;top:%3$.2f%%;background:radial-gradient(circle,rgba(%4$s,%5$.3f) 0%%,rgba(%4$s,%6$.3f) 60%%,rgba(%4$s,%7$.3f) 100%%)',
            $size, $rnd() * 100, $rnd() * 100, $colour, $alpha * 1.2, $alpha, $alpha * 0.5
        );
    }
    $asks = count($services) > 0;
    $detailCount = $asks ? 'seven' : 'six';
    $title = 'BENMP Partner Registration'.($region ? ' - '.$region : '');
    $choice = fn ($name, $value) => old($name) === $value ? 'checked' : '';
@endphp
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <title>{{ $done ? 'Thank you · ' : '' }}{{ $title }}</title>
    <meta name="theme-color" content="#100d26">
    <meta name="robots" content="noindex">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Montserrat:wght@500;600;700;800&family=Barlow:ital,wght@1,900&family=Barlow+Condensed:wght@800&family=Kaushan+Script&display=swap">
    <style>
        .benmp { --night:#100d26; --gold:#f6b519; --gold-deep:#e0a00b; --ink:#141029; --muted:#5d5875; --line:#d9d5e6; --error:#d93a3a; --error-bg:#fdeeee;
            position:relative; min-height:100vh; min-height:100dvh; display:flex; flex-direction:column; background:var(--night); color:var(--ink);
            font-family:Montserrat,system-ui,sans-serif; -webkit-font-smoothing:antialiased; overflow-x:hidden; }
        html, body { margin:0; background:#100d26; }
        .benmp *, .benmp *::before, .benmp *::after { box-sizing:border-box; }
        .benmp-bokeh { position:fixed; inset:0; pointer-events:none; overflow:hidden; }
        .benmp-bokeh i { position:absolute; border-radius:50%; filter:blur(1.5px); transform:translate(-50%,-50%); }
        .benmp-bokeh::after { content:''; position:absolute; inset:0; background:radial-gradient(120% 80% at 50% 0%, transparent 30%, rgba(16,13,38,.55) 75%, var(--night) 100%); }
        .benmp-main { position:relative; flex:1; }
        .benmp-eagle { display:block; width:54px; height:54px; border-radius:50%; margin:0 auto 14px; box-shadow:0 0 0 2px rgba(255,255,255,.9); object-fit:cover; }
        .benmp-kicker { color:#fff; font-weight:700; letter-spacing:.2em; font-size:12px; text-transform:uppercase; }
        .benmp-wordmark { color:#fff; font-family:Barlow,sans-serif; font-style:italic; font-weight:900; font-size:92px; line-height:.9; letter-spacing:-.01em; margin:14px 0 0; text-shadow:0 4px 30px rgba(0,0,0,.35); }
        .benmp-script { font-family:'Kaushan Script',cursive; color:var(--gold); font-size:40px; line-height:1; margin-top:-6px; transform:rotate(-4deg); font-weight:400; }
        .benmp-zone { display:inline-flex; margin-top:22px; background:var(--gold); color:var(--ink); font-family:'Barlow Condensed',sans-serif; font-weight:800; font-size:17px; letter-spacing:.12em; text-transform:uppercase; padding:7px 14px 6px; }
        .benmp-lede { margin:18px auto 0; max-width:300px; font-size:14px; line-height:1.5; color:rgba(255,255,255,.82); font-weight:500; }
        .benmp-quote { border-top:2px solid var(--gold); padding-top:22px; max-width:320px; color:#fff; }
        .benmp-quote i { font-size:14px; color:rgba(255,255,255,.85); }
        .benmp-quote strong { display:block; font-family:Barlow,sans-serif; font-style:italic; font-weight:900; color:var(--gold); font-size:22px; line-height:1.1; margin-top:6px; text-transform:uppercase; }
        .benmp-quote small { display:block; margin-top:10px; font-weight:700; letter-spacing:.22em; font-size:11px; }
        .benmp-foot { position:relative; margin-top:30px; background:#000; color:#fff; padding:16px 20px; display:flex; flex-direction:column; gap:4px; align-items:center; text-align:center; }
        .benmp-foot em { font-size:11.5px; font-weight:600; }
        .benmp-foot b { color:var(--gold); font-size:14px; font-weight:800; letter-spacing:.02em; }

        .bf-hero { position:relative; padding:36px 24px 64px; text-align:center; }
        .bf-hero-quote { display:none; }
        .bf-card { position:relative; background:#fff; border-radius:22px; margin:-36px 14px 0; padding:26px 20px 24px; box-shadow:0 20px 50px rgba(0,0,0,.45); }
        .bf-field { margin:0 0 22px; border:0; padding:0; min-width:0; }
        .bf-label { display:block; font-weight:700; font-size:15px; line-height:1.35; margin-bottom:8px; color:var(--ink); padding:0; }
        .bf-req { color:var(--gold-deep); margin-left:2px; }
        .bf-input { width:100%; height:54px; border:1.5px solid var(--line); border-radius:12px; padding:0 16px; font:500 16px Montserrat,system-ui,sans-serif; color:var(--ink); background:#fbfaff; outline:none; box-shadow:none; -webkit-appearance:none; appearance:none; }
        .bf-input:focus { border-color:var(--ink); box-shadow:0 0 0 4px rgba(246,181,25,.45); background:#fff; }
        .bf-input.bf-err { border-color:var(--error); background:#fff; }
        .bf-select { position:relative; }
        .bf-select select { padding-right:44px; }
        .bf-select select:invalid { color:#9c97b1; }
        .bf-select svg { position:absolute; right:16px; top:18px; pointer-events:none; }
        .bf-msg { display:flex; gap:6px; align-items:flex-start; color:var(--error); font-size:13px; font-weight:600; margin:8px 0 0; }
        .bf-choices { display:grid; gap:10px; grid-template-columns:1fr 1fr; }
        .bf-choice { position:relative; min-height:54px; border:1.5px solid var(--line); border-radius:12px; display:flex; align-items:center; justify-content:center; gap:8px; font-weight:600; font-size:14.5px; background:#fbfaff; text-align:center; line-height:1.2; padding:0 8px; cursor:pointer; color:var(--ink); -webkit-tap-highlight-color:transparent; }
        .bf-choice input { position:absolute; opacity:0; width:1px; height:1px; pointer-events:none; }
        .bf-choice:has(input:focus-visible) { box-shadow:0 0 0 4px rgba(246,181,25,.45); }
        .bf-choices.bf-err .bf-choice { border-color:var(--error); }
        .bf-choice:has(input:checked) { background:var(--ink); border-color:var(--ink); color:#fff; }
        .bf-tick { display:none; width:18px; height:18px; border-radius:50%; background:var(--gold); align-items:center; justify-content:center; flex:none; }
        .bf-choice:has(input:checked) .bf-tick { display:inline-flex; }
        .bf-note { color:var(--ink); font-size:14px; font-weight:600; line-height:1.45; margin:0 0 14px; }
        .bd-live { position:absolute; width:1px; height:1px; overflow:hidden; clip-path:inset(50%); }
        .bd-box { position:relative; display:grid; grid-template-columns:22px 1fr; gap:12px; align-items:start; margin:-8px 0 14px; padding:14px; background:#fef4d9; border:1.5px solid var(--gold); border-radius:12px; }
        .bd-box::before { content:''; position:absolute; top:-8.5px; left:calc(25% - 10px); width:14px; height:14px; background:#fef4d9; border:solid var(--gold); border-width:1.5px 0 0 1.5px; transform:rotate(45deg); }
        .bd-box p { margin:0; font-size:14.5px; font-weight:600; line-height:1.45; }
        .bd-account { grid-column:1 / -1; padding:12px 12px 2px; background:#fff; border-radius:8px; }
        .bd-account h2 { margin:0; font-size:16px; font-weight:800; line-height:1.3; }
        .bd-account dl { margin:0; }
        .bd-account dl div { display:flex; justify-content:space-between; align-items:center; gap:10px; padding:8px 0; }
        .bd-account dl div + div { border-top:1px solid var(--line); }
        .bd-account dl span { min-width:0; }
        .bd-account dt { font-size:12.5px; font-weight:600; color:var(--muted); }
        .bd-account dd { margin:0; font-size:14.5px; line-height:1.35; font-weight:700; font-variant-numeric:tabular-nums; }
        .bd-copy { flex:none; width:76px; height:44px; padding:0; border:1.5px solid var(--line); border-radius:10px; background:#fbfaff; color:var(--ink); font:700 13px Montserrat,system-ui,sans-serif; cursor:pointer; -webkit-tap-highlight-color:transparent; }
        .bd-copy.bd-on { background:var(--ink); border-color:var(--ink); color:#fff; }
        .bd-copy:focus-visible { outline:0; box-shadow:0 0 0 4px rgba(246,181,25,.45); }
        .bd-small { margin:0 0 18px; font-size:12.5px; line-height:1.5; font-weight:500; color:var(--muted); }
        .bf-btn { width:100%; height:58px; border:0; border-radius:14px; background:var(--gold); color:var(--ink); font-family:'Barlow Condensed',sans-serif; font-weight:800; font-size:21px; letter-spacing:.1em; text-transform:uppercase; display:flex; align-items:center; justify-content:center; gap:10px; margin:6px 0; box-shadow:0 6px 0 var(--gold-deep); cursor:pointer; transition:transform .08s, box-shadow .08s; }
        .bf-btn:active:not(:disabled) { transform:translateY(3px); box-shadow:0 3px 0 var(--gold-deep); }
        .bf-btn:focus-visible { outline:3px solid #fff; outline-offset:3px; }
        .bf-btn:disabled { opacity:.75; cursor:wait; }
        .bf-alert { display:flex; gap:10px; background:var(--error-bg); border:1px solid #f3c4c4; color:#8c1d1d; border-radius:12px; padding:12px 14px; font-size:13.5px; line-height:1.45; margin-bottom:22px; }
        .bf-alert b { display:block; color:var(--error); font-size:14px; }

        .bt { display:flex; flex-direction:column; align-items:center; text-align:center; color:#fff; padding:64px 28px 40px; }
        .bt-ok { width:84px; height:84px; border-radius:50%; background:var(--gold); display:flex; align-items:center; justify-content:center; margin:28px 0 22px; box-shadow:0 0 0 10px rgba(246,181,25,.18); }
        .bt-title { font-family:Barlow,sans-serif; font-style:italic; font-weight:900; font-size:56px; line-height:.95; margin:0; }
        .bt-script { margin-top:4px; font-size:32px; }
        .bt-body { max-width:320px; margin:22px auto 0; font-size:15px; line-height:1.55; color:rgba(255,255,255,.85); font-weight:500; }
        .bt-quote { margin-top:34px; }
        .bt a { color:var(--gold); font-weight:700; margin-top:26px; font-size:14px; }

        @media (min-width:1024px) {
            .benmp-foot { margin-top:0; flex-direction:row; justify-content:space-between; padding:18px 120px; }
            .benmp-foot em { font-size:14px; } .benmp-foot b { font-size:17px; }
            .bf-wrap { display:grid; grid-template-columns:1fr 600px; gap:80px; padding:80px 120px 90px; align-items:start; max-width:1440px; margin:0 auto; }
            .bf-hero { text-align:left; padding:40px 0 0; position:sticky; top:40px; }
            .bf-hero .benmp-eagle { margin:0 0 20px; width:64px; height:64px; }
            .bf-hero .benmp-kicker { font-size:15px; }
            .bf-hero .benmp-wordmark { font-size:168px; margin-top:18px; }
            .bf-hero .benmp-script { font-size:72px; margin-top:-10px; margin-left:8px; transform-origin:left; }
            .bf-hero .benmp-zone { margin-top:30px; font-size:20px; }
            .bf-hero .benmp-lede { margin:34px 0 0; max-width:460px; font-size:17px; }
            .bf-hero-quote { display:block; max-width:460px; margin-top:56px; }
            .bf-card { margin:0; padding:36px 36px 32px; border-radius:24px; }
        }
    </style>
</head>
<body>
<div class="benmp">
    <div class="benmp-bokeh" aria-hidden="true">
        @foreach ($dots as $dot)<i style="{{ $dot }}"></i>@endforeach
    </div>

    <main class="benmp-main">
        @if ($done)
            <div class="bt">
                <img class="benmp-eagle" src="/images/benmp/hjc-eagle.png" alt="">
                <div class="benmp-kicker">Healing Jesus Campaign</div>
                <div class="bt-ok" aria-hidden="true">
                    <svg width="40" height="40" viewBox="0 0 24 24" fill="none" stroke="#141029" stroke-width="3.2"><path d="M4.5 12.75l6 6 9-13.5"/></svg>
                </div>
                <h1 class="bt-title">THANK YOU</h1>
                <div class="benmp-script bt-script">for partnering with us</div>
                <p class="bt-body">Your BENMP registration is in. God bless you for standing with the campaign.</p>
                <div class="benmp-quote bt-quote">
                    <i>"The fruit of the righteous is a tree of life; and</i>
                    <strong>He that winneth souls is wise."</strong>
                    <small>PROVERBS 11:30</small>
                </div>
                <a href="/benmp">Register someone else</a>
            </div>
        @else
            <div class="bf-wrap">
                <div class="bf-hero">
                    <img class="benmp-eagle" src="/images/benmp/hjc-eagle.png" alt="">
                    <div class="benmp-kicker">Healing Jesus Campaign</div>
                    <h1 class="benmp-wordmark">BENMP</h1>
                    <div class="benmp-script">Partner Registration</div>
                    @if ($region)<div class="benmp-zone">{{ $region }}</div>@endif
                    <p class="benmp-lede">For new and existing BENMP partners{{ $region ? ' in '.$region : '' }}. Please fill in all {{ $detailCount }} details.</p>
                    <div class="benmp-quote bf-hero-quote">
                        <i>"The fruit of the righteous is a tree of life; and</i>
                        <strong>He that winneth souls is wise."</strong>
                        <small>PROVERBS 11:30</small>
                    </div>
                </div>

                @if ($closed)
                    <div class="bf-card">
                        <p class="bf-label">Registration is closed</p>
                        <p style="margin:0;color:var(--muted);line-height:1.5;">BENMP partner registration is closed for now. Thank you for your interest.</p>
                    </div>
                @else
                    <form class="bf-card" method="POST" action="/benmp" novalidate id="benmp-form">
                        @csrf
                        @if ($errors->any())
                            <div class="bf-alert" role="alert">
                                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="#d93a3a" stroke-width="2.4" aria-hidden="true"><circle cx="12" cy="12" r="10"/><path d="M12 7v6M12 16.5v.5"/></svg>
                                <div><b>{{ $errors->count() === 1 ? '1 detail needs fixing' : $errors->count().' details need fixing' }}</b>They're marked in red below.</div>
                            </div>
                        @endif

                        <div class="bf-field">
                            <label class="bf-label" for="full_name">Full name<span class="bf-req" aria-hidden="true">*</span></label>
                            <input class="bf-input @error('full_name') bf-err @enderror" id="full_name" name="full_name" type="text" autocomplete="name" value="{{ old('full_name') }}" required maxlength="255">
                            @error('full_name')<p class="bf-msg">{{ $message }}</p>@enderror
                        </div>

                        <fieldset class="bf-field">
                            <legend class="bf-label">Are you already a partner or a new partner?<span class="bf-req" aria-hidden="true">*</span></legend>
                            <div class="bf-choices @error('partner_status') bf-err @enderror">
                                @foreach (\App\Models\BenmpRegistration::PARTNER_LABELS as $value => $label)
                                    <label class="bf-choice"><input type="radio" name="partner_status" value="{{ $value }}" {{ $choice('partner_status', $value) }} required><span class="bf-tick" aria-hidden="true"><svg width="10" height="10" viewBox="0 0 24 24" fill="none" stroke="#141029" stroke-width="4"><path d="M4 12l5 5L20 6"/></svg></span>{{ $label }}</label>
                                @endforeach
                            </div>
                            @error('partner_status')<p class="bf-msg">{{ $message }}</p>@enderror
                        </fieldset>

                        @if ($asks)
                            <div class="bf-field">
                                <label class="bf-label" for="gathering_service">Gathering service<span class="bf-req" aria-hidden="true">*</span></label>
                                <div class="bf-select">
                                    <select class="bf-input @error('gathering_service') bf-err @enderror" id="gathering_service" name="gathering_service" required>
                                        <option value="" disabled {{ old('gathering_service') ? '' : 'selected' }}>Choose your gathering service</option>
                                        @foreach ($services as $service)
                                            <option value="{{ $service }}" @selected(old('gathering_service') === $service)>{{ $service }}</option>
                                        @endforeach
                                    </select>
                                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="#141029" stroke-width="2.4" aria-hidden="true"><path d="M6 9l6 6 6-6"/></svg>
                                </div>
                                @error('gathering_service')<p class="bf-msg">{{ $message }}</p>@enderror
                            </div>
                        @endif

                        <div class="bf-field">
                            <label class="bf-label" for="telephone_number">Telephone number<span class="bf-req" aria-hidden="true">*</span></label>
                            <input class="bf-input @error('telephone_number') bf-err @enderror" id="telephone_number" name="telephone_number" type="tel" autocomplete="tel" value="{{ old('telephone_number') }}" required maxlength="40">
                            @error('telephone_number')<p class="bf-msg">{{ $message }}</p>@enderror
                        </div>

                        <div class="bf-field">
                            <label class="bf-label" for="whatsapp_number">WhatsApp number<span class="bf-req" aria-hidden="true">*</span></label>
                            <input class="bf-input @error('whatsapp_number') bf-err @enderror" id="whatsapp_number" name="whatsapp_number" type="tel" autocomplete="tel" value="{{ old('whatsapp_number') }}" required maxlength="40">
                            @error('whatsapp_number')<p class="bf-msg">{{ $message }}</p>@enderror
                        </div>

                        <div class="bf-field">
                            <label class="bf-label" for="monthly_amount">Monthly amount you would like to donate<span class="bf-req" aria-hidden="true">*</span></label>
                            <input class="bf-input @error('monthly_amount') bf-err @enderror" id="monthly_amount" name="monthly_amount" type="number" inputmode="decimal" step="any" min="0" value="{{ old('monthly_amount') }}" required>
                            @error('monthly_amount')<p class="bf-msg">{{ $message }}</p>@enderror
                        </div>

                        <fieldset class="bf-field">
                            <legend class="bf-label">Mode of payment<span class="bf-req" aria-hidden="true">*</span></legend>
                            <div class="bf-choices @error('mode_of_payment') bf-err @enderror">
                                @foreach (\App\Models\BenmpRegistration::PAYMENT_MODES as $mode)
                                    <label class="bf-choice"><input type="radio" name="mode_of_payment" value="{{ $mode }}" {{ $choice('mode_of_payment', $mode) }} required><span class="bf-tick" aria-hidden="true"><svg width="10" height="10" viewBox="0 0 24 24" fill="none" stroke="#141029" stroke-width="4"><path d="M4 12l5 5L20 6"/></svg></span>{{ $mode }}</label>
                                @endforeach
                            </div>
                            @error('mode_of_payment')<p class="bf-msg">{{ $message }}</p>@enderror
                        </fieldset>

                        @if ($accounts)
                            <span class="bd-live" id="bd-live" aria-live="polite"></span>
                            <div id="bd" @if (old('mode_of_payment') !== 'Bank') hidden @endif>
                                <div class="bd-box">
                                    <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 10l9-6 9 6z"/><path d="M5.5 10v8M10 10v8M14 10v8M18.5 10v8M3 20.5h18"/></svg>
                                    <p id="bd-note">Paying by bank? Please set up your monthly standing order before you register.</p>
                                    @foreach ($accounts as $area => $rows)
                                        <section class="bd-account" aria-label="{{ $area }}">
                                            <h2>{{ $area }}</h2>
                                            <dl>
                                                @foreach ($rows as $row)
                                                    <div>
                                                        <span><dt>{{ $row['label'] }}</dt><dd>{{ $row['value'] }}</dd></span>
                                                        @if ($row['copy'] ?? true)
                                                            <button type="button" class="bd-copy" data-label="{{ $row['label'] }}" aria-label="Copy {{ $area }} {{ $row['label'] }}">Copy</button>
                                                        @endif
                                                    </div>
                                                @endforeach
                                            </dl>
                                        </section>
                                    @endforeach
                                </div>
                                <p class="bd-small">Please check that the payment details are correct for all transfers. Any monies paid to the church accounts are strictly non-refundable and non-transferable.</p>
                            </div>
                        @else
                            <p class="bf-note">Paying by bank? Please set up your monthly standing order before you register.</p>
                        @endif

                        <button type="submit" class="bf-btn" id="benmp-submit">Register</button>
                    </form>
                    <script>
                        document.getElementById('benmp-form').addEventListener('submit', function () {
                            var b = document.getElementById('benmp-submit');
                            setTimeout(function () { b.disabled = true; b.textContent = 'Sending…'; }, 0);
                        });
                    </script>
                    @if ($accounts)
                        <script>
                            (function () {
                                var form = document.getElementById('benmp-form');
                                var box = document.getElementById('bd');
                                var live = document.getElementById('bd-live');

                                function sync() {
                                    var picked = form.querySelector('input[name=mode_of_payment]:checked');
                                    box.hidden = !picked || picked.value !== 'Bank';
                                }
                                form.addEventListener('change', function (e) {
                                    if (e.target.name !== 'mode_of_payment') return;
                                    sync();
                                    live.textContent = box.hidden ? '' : document.getElementById('bd-note').textContent;
                                });
                                // The browser can restore the choice on reload or Back.
                                window.addEventListener('pageshow', sync);

                                box.addEventListener('click', async function (e) {
                                    var button = e.target.closest('.bd-copy');
                                    if (!button) return;
                                    var value = button.parentNode.querySelector('dd');
                                    var label = button.dataset.label;
                                    // Some bank apps cut off a pasted IBAN that has spaces.
                                    var text = label === 'IBAN' ? value.textContent.replace(/\s/g, '') : value.textContent;
                                    live.textContent = '';
                                    try {
                                        await navigator.clipboard.writeText(text);
                                    } catch (err) {
                                        // Copying is blocked in some in-app browsers: select it to copy by hand.
                                        window.getSelection().selectAllChildren(value);
                                        return;
                                    }
                                    button.classList.add('bd-on');
                                    button.textContent = 'Copied';
                                    live.textContent = label + ' copied';
                                    clearTimeout(button.timer);
                                    button.timer = setTimeout(function () {
                                        button.classList.remove('bd-on');
                                        button.textContent = 'Copy';
                                    }, 2000);
                                });
                            })();
                        </script>
                    @endif
                @endif
            </div>
        @endif
    </main>

    <footer class="benmp-foot">
        <em>BENMP: Beautiful Excited Nice Mood-changing Partner</em>
        <b>benmp.com</b>
    </footer>
</div>
</body>
</html>
