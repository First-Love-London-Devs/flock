<!DOCTYPE html>
<html lang="en-GB">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow, noarchive, nosnippet">
<meta name="referrer" content="no-referrer">
<meta name="format-detection" content="telephone=no">
<title>Safeguarding Concern Report</title>
<style>
    * { box-sizing: border-box; }
    html { -webkit-text-size-adjust: 100%; }
    body { margin: 0; background: #fff; color: #1a1a1a; font-family: Arial, Helvetica, sans-serif; font-size: 15px; line-height: 1.45; }
    .page { max-width: 660px; margin: 0 auto; padding: 18px 16px 120px; }
    .head { display: flex; align-items: center; gap: 14px; }
    .head .church { font-weight: bold; font-size: 17px; flex: none; max-width: 40%; }
    .meta { border-collapse: collapse; flex: 1; font-size: 13px; }
    .meta td { border: 1px solid #222; padding: 5px 8px; }
    .meta td.k { width: 42%; }
    h1 { font-size: 20px; text-align: center; text-decoration: underline; margin: 22px 0 18px; }
    h2 { color: #2f5596; font-size: 17px; margin: 26px 0 10px; }
    h3 { font-size: 15px; margin: 0 0 10px; }
    hr { border: 0; border-top: 1px solid #ddd; margin: 22px 0 0; }
    .danger { background: #fde8e8; border-left: 4px solid #c62828; color: #b71c1c; font-weight: bold; padding: 10px 12px; margin: 0 0 12px; }
    ul.rules { margin: 0; padding-left: 20px; }
    ul.rules li { margin: 4px 0; }
    .intro { color: #444; margin: -2px 0 12px; }
    .warn { color: #b71c1c; font-weight: bold; margin: -2px 0 12px; }
    .field { margin: 0 0 14px; }
    .field > label, .field > .label { display: block; font-weight: bold; margin: 0 0 5px; }
    .req { color: #c62828; }
    .hint { font-weight: normal; color: #555; }
    input[type=text], input[type=date], input[type=datetime-local], select, textarea {
        width: 100%; font: inherit; font-size: 16px; color: inherit; padding: 9px 10px; border: 1px solid #999; border-radius: 3px; background: #fff;
    }
    textarea { min-height: 92px; resize: vertical; }
    input:focus, select:focus, textarea:focus { outline: 2px solid #2f5596; outline-offset: 1px; }
    .choices label { display: flex; align-items: flex-start; gap: 8px; font-weight: normal; margin: 6px 0; cursor: pointer; }
    .choices input { margin-top: 3px; width: 18px; height: 18px; flex: none; }
    .inline { display: flex; align-items: center; gap: 8px; font-weight: normal; margin-top: 8px; cursor: pointer; }
    .inline input { width: 18px; height: 18px; }
    .person { border: 1px solid #ccc; border-radius: 4px; padding: 14px; margin: 0 0 12px; }
    .person-top { display: flex; justify-content: space-between; align-items: center; }
    .link-btn { background: none; border: 0; color: #2f5596; font: inherit; text-decoration: underline; cursor: pointer; padding: 4px 0; }
    .btn-secondary { background: #fff; border: 1px solid #2f5596; color: #2f5596; font: inherit; font-weight: bold; padding: 9px 14px; border-radius: 3px; cursor: pointer; }
    .error { color: #c62828; font-size: 14px; margin-top: 5px; }
    .has-error input, .has-error select, .has-error textarea { border-color: #c62828; }
    .bar { position: fixed; left: 0; right: 0; bottom: 0; background: #fff; border-top: 1px solid #ddd; padding: 12px 16px calc(12px + env(safe-area-inset-bottom)); }
    .bar-inner { max-width: 660px; margin: 0 auto; display: flex; align-items: center; justify-content: flex-end; gap: 12px; }
    .bar-msg { flex: 1; font-size: 14px; color: #c62828; }
    .btn { background: #2f5596; color: #fff; border: 0; font: inherit; font-weight: bold; padding: 12px 20px; border-radius: 3px; cursor: pointer; }
    .btn[disabled] { opacity: .6; cursor: default; }
    .hp { position: absolute; left: -10000px; width: 1px; height: 1px; overflow: hidden; }
    .done { text-align: center; padding: 40px 6px; }
    .done h2 { color: #2f5596; font-size: 22px; }
    .done p { max-width: 460px; margin: 10px auto; }
    .private { font-size: 13px; color: #555; margin-top: 24px; }
    noscript p { background: #fff4e5; border: 1px solid #f0b35b; padding: 10px; }
    @media (max-width: 480px) {
        .head { flex-direction: column; align-items: stretch; }
        .head .church { align-self: center; max-width: none; }
        h1 { font-size: 18px; }
        .bar-inner { flex-direction: column-reverse; align-items: stretch; }
        .btn { width: 100%; }
    }
</style>
</head>
<body>
<main class="page" id="page">
    <div class="head">
        <div class="church">{{ $church }}</div>
        <table class="meta">
            <tr><td class="k">Form</td><td>Initial Safeguarding Concern Report</td></tr>
            <tr><td class="k">Classification</td><td><strong>Strictly confidential</strong></td></tr>
            <tr><td class="k">Send to</td><td>Designated Safeguarding Lead</td></tr>
        </table>
    </div>

    <h1>{{ $church }} Initial Safeguarding Concern Report</h1>

    <noscript><p>This form needs JavaScript switched on to send your report. If you cannot switch it on, phone your Designated Safeguarding Lead.</p></noscript>

    <form id="report" novalidate autocomplete="off">
        <h2>Before you start</h2>
        <div class="danger">If anyone is in immediate danger, call {{ $emergency }} now. Fill in this form afterwards.</div>
        <ul class="rules">
            <li>Record only what you were told or saw. Where you can, use the person's own words.</li>
            <li>Do not investigate, and do not contact the person the concern is about.</li>
            <li>Never promise to keep what you were told a secret.</li>
            <li>Complete this as soon as possible, ideally within 24 hours.</li>
            <li>Send the finished report only to your Designated Safeguarding Lead, never to a group chat.</li>
        </ul>
        <hr>

        <div class="hp" aria-hidden="true">
            <label for="{{ $honeypot }}">Leave this empty</label>
            <input type="text" id="{{ $honeypot }}" name="{{ $honeypot }}" tabindex="-1" autocomplete="off">
        </div>
        <input type="hidden" name="form_token" value="{{ $formToken }}">

        <h2>Report details</h2>
        <div class="field" data-field="church_branch">
            <label for="f-church_branch">Church branch <span class="req">*</span></label>
            <input type="text" id="f-church_branch" name="church_branch" maxlength="255" required>
        </div>
        <div class="field" data-field="branch_leader">
            <label for="f-branch_leader">Branch leader</label>
            <input type="text" id="f-branch_leader" name="branch_leader" maxlength="255">
        </div>
        <div class="field" data-field="reported_at">
            <label for="f-reported_at">Date and time the concern was reported to you <span class="req">*</span></label>
            <input type="datetime-local" id="f-reported_at" name="reported_at" data-kind="datetime" required>
        </div>
        <div class="field" data-field="incident_date">
            <label for="f-incident_date">Date of incident</label>
            <input type="date" id="f-incident_date" name="incident_date" data-kind="date">
            <label class="inline"><input type="checkbox" name="incident_date_unknown" data-kind="bool"> Exact date not known</label>
        </div>
        <div class="field" data-field="incident_timing">
            <label for="f-incident_timing">If the exact date is not known, give the approximate timing</label>
            <input type="text" id="f-incident_timing" name="incident_timing" maxlength="255" placeholder="For example, early October, or about a month before it was shared">
        </div>
        <hr>

        <h2>1. Individuals involved</h2>
        <p class="intro">Add each person involved, including the person at risk, anyone alleged to have caused harm and any witnesses. Leave out details you do not know.</p>
        <div id="people"></div>
        <div class="field" data-field="people">
            <button type="button" class="btn-secondary" id="add-person">Add another person</button>
        </div>
        <hr>

        <h2>2. Nature of safeguarding concern</h2>
        <div class="field" data-field="at_risk">
            <span class="label">Who is at risk?</span>
            <div class="choices">
                @foreach ($options['at_risk'] as $o)
                    <label><input type="radio" name="at_risk" value="{{ $o }}"> {{ $o }}</label>
                @endforeach
            </div>
        </div>
        <div class="field" data-field="concern_types">
            <span class="label">Type of concern <span class="req">*</span> <span class="hint">(tick all that apply)</span></span>
            <div class="choices">
                @foreach ($options['concern_types'] as $o)
                    <label><input type="checkbox" name="concern_types" value="{{ $o }}" data-kind="list"> {{ $o }}</label>
                @endforeach
            </div>
        </div>
        <div class="field" data-field="concern_other">
            <label for="f-concern_other">If other, please describe</label>
            <textarea id="f-concern_other" name="concern_other" maxlength="5000"></textarea>
        </div>
        <hr>

        <h2>3. Source of information</h2>
        <div class="field" data-field="came_to_attention">
            <span class="label">How did this concern come to your attention?</span>
            <div class="choices">
                @foreach ($options['came_to_attention'] as $o)
                    <label><input type="radio" name="came_to_attention" value="{{ $o }}"> {{ $o }}</label>
                @endforeach
            </div>
        </div>
        <div class="field" data-field="shared_by">
            <label for="f-shared_by">Who shared the information? <span class="hint">(name and relationship to the person at risk)</span></label>
            <input type="text" id="f-shared_by" name="shared_by" maxlength="255">
        </div>
        <div class="field" data-field="shared_how">
            <label for="f-shared_how">How was it shared?</label>
            <select id="f-shared_how" name="shared_how">
                <option value="">Choose…</option>
                @foreach ($options['shared_how'] as $o)<option>{{ $o }}</option>@endforeach
            </select>
        </div>
        <div class="field" data-field="received_at">
            <label for="f-received_at">Date and time you received the information</label>
            <input type="datetime-local" id="f-received_at" name="received_at" data-kind="datetime">
        </div>
        <hr>

        <h2>4. Details of safeguarding concern</h2>
        <p class="intro">Stick to the facts. Write down what was said and what you saw, and keep facts separate from your opinion.</p>
        <div class="field" data-field="what_happened">
            <label for="f-what_happened">What happened? <span class="req">*</span> <span class="hint">(include what, when, where, who)</span></label>
            <textarea id="f-what_happened" name="what_happened" maxlength="5000" required style="min-height: 140px"></textarea>
        </div>
        <div class="field" data-field="own_words">
            <label for="f-own_words">The person's own words</label>
            <textarea id="f-own_words" name="own_words" maxlength="5000"></textarea>
        </div>
        <div class="field" data-field="where_happened">
            <label for="f-where_happened">Where did it happen?</label>
            <textarea id="f-where_happened" name="where_happened" maxlength="5000"></textarea>
        </div>
        <div class="field" data-field="others_present">
            <label for="f-others_present">Was anyone else present?</label>
            <textarea id="f-others_present" name="others_present" maxlength="5000"></textarea>
        </div>
        <div class="field" data-field="injuries_signs">
            <label for="f-injuries_signs">Any injuries, signs or changes in behaviour you noticed</label>
            <textarea id="f-injuries_signs" name="injuries_signs" maxlength="5000"></textarea>
        </div>
        <hr>

        <h2>5. Immediate safety and welfare</h2>
        <div class="field" data-field="immediate_danger">
            <span class="label">Is anyone in immediate danger? <span class="req">*</span></span>
            <div class="choices">
                @foreach ($options['yes_no_not_sure'] as $o)
                    <label><input type="radio" name="immediate_danger" value="{{ $o }}"> {{ $o }}</label>
                @endforeach
            </div>
        </div>
        <div class="field" data-field="current_location_safe">
            <label for="f-current_location_safe">Where is the person now, and are they safe?</label>
            <textarea id="f-current_location_safe" name="current_location_safe" maxlength="5000"></textarea>
        </div>
        <div class="field" data-field="support_needed">
            <span class="label">Immediate support needed <span class="hint">(tick all that apply)</span></span>
            <div class="choices">
                @foreach ($options['support_needed'] as $o)
                    <label><input type="checkbox" name="support_needed" value="{{ $o }}" data-kind="list"> {{ $o }}</label>
                @endforeach
            </div>
        </div>
        <div class="field" data-field="support_details">
            <label for="f-support_details">Details of support needed or given</label>
            <textarea id="f-support_details" name="support_details" maxlength="5000"></textarea>
        </div>
        <hr>

        <h2>6. Actions taken so far</h2>
        <div class="field" data-field="contacted">
            <span class="label">Who has been contacted? <span class="hint">(tick all that apply)</span></span>
            <div class="choices">
                @foreach ($options['contacted'] as $o)
                    <label><input type="checkbox" name="contacted" value="{{ $o }}" data-kind="list"> {{ $o }}</label>
                @endforeach
            </div>
        </div>
        <div class="field" data-field="action_details">
            <label for="f-action_details">Details of actions taken <span class="hint">(who, when, what was said, reference numbers)</span></label>
            <textarea id="f-action_details" name="action_details" maxlength="5000"></textarea>
        </div>
        <div class="field" data-field="told_next_steps">
            <span class="label">Was the person told what will happen next?</span>
            <div class="choices">
                @foreach ($options['told_next_steps'] as $o)
                    <label><input type="radio" name="told_next_steps" value="{{ $o }}"> {{ $o }}</label>
                @endforeach
            </div>
        </div>
        <hr>

        <h2>7. Supporting evidence</h2>
        <p class="warn">Do not copy, forward or keep any image of a sexual nature involving a child. Report it to the police instead.</p>
        <div class="field" data-field="evidence">
            <span class="label">Is there any supporting evidence?</span>
            <div class="choices">
                @foreach ($options['yes_no_not_sure'] as $o)
                    <label><input type="radio" name="evidence" value="{{ $o }}"> {{ $o }}</label>
                @endforeach
            </div>
        </div>
        <div class="field" data-field="evidence_description">
            <label for="f-evidence_description">Describe the evidence</label>
            <textarea id="f-evidence_description" name="evidence_description" maxlength="5000"></textarea>
        </div>
        <div class="field" data-field="evidence_location">
            <label for="f-evidence_location">Where is it kept, and who holds it?</label>
            <textarea id="f-evidence_location" name="evidence_location" maxlength="5000"></textarea>
        </div>
        <hr>

        <h2>8. Outstanding concerns</h2>
        <div class="field" data-field="unanswered">
            <label for="f-unanswered">Unanswered questions or ongoing risks</label>
            <textarea id="f-unanswered" name="unanswered" maxlength="5000"></textarea>
        </div>
        <div class="field" data-field="others_at_risk">
            <span class="label">Could anyone else be at risk?</span>
            <div class="choices">
                @foreach ($options['yes_no_not_sure'] as $o)
                    <label><input type="radio" name="others_at_risk" value="{{ $o }}"> {{ $o }}</label>
                @endforeach
            </div>
        </div>
        <div class="field" data-field="others_at_risk_details">
            <label for="f-others_at_risk_details">If yes, who and why?</label>
            <textarea id="f-others_at_risk_details" name="others_at_risk_details" maxlength="5000"></textarea>
        </div>
        <hr>

        <h2>9. Safeguarding action plan</h2>
        <div class="field" data-field="next_steps">
            <label for="f-next_steps">Next steps <span class="hint">(what, who, by when)</span></label>
            <textarea id="f-next_steps" name="next_steps" maxlength="5000"></textarea>
        </div>
        <div class="field" data-field="review_date">
            <label for="f-review_date">Review date</label>
            <input type="date" id="f-review_date" name="review_date" data-kind="date">
        </div>
        <hr>

        <h2>10. Submission details</h2>
        <div class="field" data-field="submitter_name">
            <label for="f-submitter_name">Your name <span class="req">*</span></label>
            <input type="text" id="f-submitter_name" name="submitter_name" maxlength="255" required>
        </div>
        <div class="field" data-field="submitter_position">
            <label for="f-submitter_position">Your position</label>
            <input type="text" id="f-submitter_position" name="submitter_position" maxlength="255">
        </div>
        <div class="field" data-field="submitter_contact">
            <label for="f-submitter_contact">Your phone number or email</label>
            <input type="text" id="f-submitter_contact" name="submitter_contact" maxlength="255">
        </div>
        <div class="field">
            <span class="label">Date and time submitted</span>
            <span class="hint">Added automatically when you send the report.</span>
        </div>
        <div class="field" data-field="submitted_to">
            <label for="f-submitted_to">Submitted to <span class="hint">(name and role)</span></label>
            <input type="text" id="f-submitted_to" name="submitted_to" maxlength="255" placeholder="Designated Safeguarding Lead">
        </div>
        <div class="field" data-field="additional_info">
            <label for="f-additional_info">Additional information received</label>
            <textarea id="f-additional_info" name="additional_info" maxlength="5000"></textarea>
        </div>
        <div class="field" data-field="confirmed">
            <label class="inline"><input type="checkbox" name="confirmed" data-kind="bool" required> I confirm this report is accurate and complete to the best of my knowledge. <span class="req">*</span></label>
        </div>

        <p class="private">When you finish, your report goes straight to {{ $church }}'s Designated Safeguarding Lead as a locked PDF. Nothing you type is kept anywhere else, and you will not be able to see the report again after sending it.</p>
    </form>

    <section class="done" id="done" hidden>
        <h2>Thank you</h2>
        <p>Your report has been sent to the Designated Safeguarding Lead.</p>
        <p>You do not need to keep a copy. If anyone is in immediate danger, call {{ $emergency }}.</p>
    </section>
</main>

<div class="bar" id="bar">
    <div class="bar-inner">
        <div class="bar-msg" id="bar-msg" role="alert" aria-live="assertive"></div>
        <button type="submit" form="report" class="btn" id="send">Finish and create report</button>
    </div>
</div>

<template id="person-template">
    <div class="person">
        <div class="person-top"><h3>Person <span class="n"></span></h3><button type="button" class="link-btn remove">Remove</button></div>
        <div class="field" data-p="full_name"><label>Full name</label><input type="text" maxlength="255" data-key="full_name"></div>
        <div class="field" data-p="role"><label>Role in this concern</label>
            <select data-key="role"><option value="">Choose…</option>@foreach ($options['person_roles'] as $o)<option>{{ $o }}</option>@endforeach</select></div>
        <div class="field" data-p="age_or_dob"><label>Age or date of birth</label><input type="text" maxlength="255" data-key="age_or_dob"></div>
        <div class="field" data-p="child_or_adult"><label>Child or adult</label>
            <select data-key="child_or_adult"><option value="">Choose…</option>@foreach ($options['child_or_adult'] as $o)<option>{{ $o }}</option>@endforeach</select></div>
        <div class="field" data-p="connection"><label>Connection to the church</label>
            <select data-key="connection"><option value="">Choose…</option>@foreach ($options['connections'] as $o)<option>{{ $o }}</option>@endforeach</select></div>
        <div class="field" data-p="contact"><label>Contact details or address</label><textarea maxlength="1000" data-key="contact" style="min-height: 64px"></textarea></div>
        <div class="field" data-p="parent_carer"><label>Parent or carer name (if a child)</label><input type="text" maxlength="255" data-key="parent_carer"></div>
    </div>
</template>

<script nonce="{{ $nonce }}">
(function () {
    var form = document.getElementById('report');
    var people = document.getElementById('people');
    var tpl = document.getElementById('person-template');
    var send = document.getElementById('send');
    var barMsg = document.getElementById('bar-msg');
    var MAX_PEOPLE = 20;
    var dirty = false;
    var months = ['Jan','Feb','Mar','Apr','May','Jun','Jul','Aug','Sep','Oct','Nov','Dec'];

    function renumber() {
        var blocks = people.querySelectorAll('.person');
        blocks.forEach(function (b, i) {
            b.querySelector('.n').textContent = i + 1;
            b.dataset.index = i;
            b.querySelector('.remove').hidden = blocks.length === 1;
            b.querySelectorAll('[data-key]').forEach(function (el) {
                var id = 'p' + i + '-' + el.dataset.key;
                el.id = id;
                el.closest('.field').querySelector('label').htmlFor = id;
                el.closest('.field').dataset.field = 'people.' + i + '.' + el.dataset.key;
            });
        });
        document.getElementById('add-person').hidden = blocks.length >= MAX_PEOPLE;
    }
    function addPerson() {
        var node = tpl.content.firstElementChild.cloneNode(true);
        node.querySelector('.remove').addEventListener('click', function () { node.remove(); renumber(); });
        people.appendChild(node);
        renumber();
        return node;
    }
    document.getElementById('add-person').addEventListener('click', function () {
        addPerson().querySelector('input').focus();
    });
    addPerson();

    form.addEventListener('input', function () { dirty = true; });
    window.addEventListener('beforeunload', function (e) { if (dirty) { e.preventDefault(); e.returnValue = ''; } });

    function pad(n) { return (n < 10 ? '0' : '') + n; }
    function fmtDate(v) { var p = v.split('-'); return p.length === 3 ? (+p[2]) + ' ' + months[+p[1] - 1] + ' ' + p[0] : v; }
    function fmtDateTime(v) { var p = v.split('T'); return p.length === 2 ? fmtDate(p[0]) + ', ' + p[1].slice(0, 5) : v; }

    function collect() {
        var data = { people: [] };
        form.querySelectorAll('input[name], select[name], textarea[name]').forEach(function (el) {
            var kind = el.dataset.kind;
            if (kind === 'list') {
                data[el.name] = data[el.name] || [];
                if (el.checked) data[el.name].push(el.value);
            } else if (kind === 'bool') {
                data[el.name] = el.checked;
            } else if (el.type === 'radio') {
                if (el.checked) data[el.name] = el.value;
            } else if (el.value !== '') {
                data[el.name] = kind === 'date' ? fmtDate(el.value) : kind === 'datetime' ? fmtDateTime(el.value) : el.value;
            }
        });
        people.querySelectorAll('.person').forEach(function (b) {
            var p = {};
            b.querySelectorAll('[data-key]').forEach(function (el) { if (el.value !== '') p[el.dataset.key] = el.value; });
            data.people.push(p);
        });
        return data;
    }

    function clearErrors() {
        form.querySelectorAll('.has-error').forEach(function (f) { f.classList.remove('has-error'); });
        form.querySelectorAll('.error').forEach(function (e) { e.remove(); });
        barMsg.textContent = '';
    }
    function showError(key, message) {
        var field = form.querySelector('[data-field="' + key + '"]') || form.querySelector('[data-field="' + key.split('.')[0] + '"]');
        if (!field) return null;
        if (!field.querySelector('.error')) {
            var e = document.createElement('div');
            e.className = 'error';
            e.textContent = message;
            field.appendChild(e);
        }
        field.classList.add('has-error');
        return field;
    }
    function checkRequired() {
        var errors = {};
        var d = collect();
        if (!d.church_branch || !d.church_branch.trim()) errors.church_branch = 'Enter the church branch.';
        if (!d.reported_at) errors.reported_at = 'Enter when the concern was reported to you.';
        if (!d.concern_types.length) errors.concern_types = 'Tick at least one type of concern.';
        if (!d.what_happened || !d.what_happened.trim()) errors.what_happened = 'Describe what happened.';
        if (!d.immediate_danger) errors.immediate_danger = 'Say whether anyone is in immediate danger.';
        if (!d.submitter_name || !d.submitter_name.trim()) errors.submitter_name = 'Enter your name.';
        if (!d.confirmed) errors.confirmed = 'Tick to confirm the report is accurate and complete.';
        return errors;
    }
    function showErrors(errors) {
        var first = null;
        Object.keys(errors).forEach(function (k) {
            var msg = Array.isArray(errors[k]) ? errors[k][0] : errors[k];
            var f = showError(k, msg);
            if (!first && f) first = f;
        });
        barMsg.textContent = 'Some answers need another look before the report can be sent.';
        if (first) {
            first.scrollIntoView({ behavior: 'smooth', block: 'center' });
            var input = first.querySelector('input, select, textarea');
            if (input) setTimeout(function () { input.focus({ preventScroll: true }); }, 300);
        }
    }

    var busy = false;
    form.addEventListener('submit', function (e) {
        e.preventDefault();
        if (busy) return;
        clearErrors();
        var local = checkRequired();
        if (Object.keys(local).length) { showErrors(local); return; }

        busy = true;
        send.disabled = true;
        send.textContent = 'Sending…';

        fetch(window.location.pathname, {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', 'Accept': 'application/json' },
            credentials: 'omit',
            cache: 'no-store',
            body: JSON.stringify(collect())
        }).then(function (res) {
            return res.json().catch(function () { return {}; }).then(function (body) { return { status: res.status, body: body }; });
        }).then(function (r) {
            if (r.status === 201) {
                dirty = false;
                form.reset();
                form.remove();
                document.getElementById('bar').remove();
                document.getElementById('done').hidden = false;
                window.scrollTo(0, 0);
                return;
            }
            if (r.status === 422 && r.body.errors) {
                showErrors(r.body.errors);
            } else if (r.status === 429) {
                barMsg.textContent = (r.body && r.body.message) || 'Too many reports have been sent from here, so this one was not sent. Please phone your Designated Safeguarding Lead instead. If anyone is in immediate danger, call ' + @json($emergency) + '.';
            } else {
                barMsg.textContent = (r.body && r.body.message) || 'Your report could not be sent. Nothing has been saved. Please try again, and if it keeps failing, phone your Designated Safeguarding Lead.';
            }
        }).catch(function () {
            barMsg.textContent = 'Your report could not be sent. Check your internet connection and try again. Your answers are still here.';
        }).then(function () {
            busy = false;
            if (send.isConnected) { send.disabled = false; send.textContent = 'Finish and create report'; }
        });
    });
})();
</script>
</body>
</html>
