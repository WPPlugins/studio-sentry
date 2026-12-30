const { useState, useMemo, useEffect } = React;

// ─── API helper ─────────────────────────────────────────────────────
const API = {
    base: (window.sentryConfig && window.sentryConfig.restUrl) || '/wp-json/sentry/v1/',
    nonce: (window.sentryConfig && window.sentryConfig.nonce) || '',

    async get(endpoint) {
        const res = await fetch(this.base + endpoint, {
            headers: { 'X-WP-Nonce': this.nonce }
        });
        if (!res.ok) throw await res.json();
        return res.json();
    },

    async post(endpoint, data) {
        const res = await fetch(this.base + endpoint, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'X-WP-Nonce': this.nonce,
            },
            body: JSON.stringify(data),
        });
        const json = await res.json();
        if (!res.ok) throw json;
        return json;
    }
};

// ─── Config from WP ─────────────────────────────────────────────────
const CONFIG = (window.sentryConfig && window.sentryConfig.settings) || {};
const MAX_CLASSES = CONFIG.max_classes_per_reg || 5;
const SEASON_MODE = CONFIG.season_mode || 'closed';
const SEASON_LABEL = CONFIG.season_label || '';
const STUDIO_PHONE = CONFIG.studio_phone || 'the studio';
const STUDIO_EMAIL = CONFIG.studio_email || '';
const STUDIO_NAME = CONFIG.studio_name || 'the studio';
const STUDIO_WEBSITE = (CONFIG.studio_website || '').replace(/^https?:\/\//, '').replace(/\/$/, '');
const TODAY = new Date().toISOString().slice(0, 10);

// ─── Studio words and the form's questions (2.1.0) ─────────────────
// The studio type's words ("Dancer", "Type of dance") and the field registry (Sentry_Fields::public_schema).
const LABELS = CONFIG.labels || {};
const SL = LABELS.Student || 'Student';          // heading word: "Student", "Dancer"
const sl = LABELS.student || 'student';
const STYLE_LABEL = LABELS.style || 'Style';
const FORM = CONFIG.form || null;                 // null on an older server: the form works as before
const FORM_FIELDS = (FORM && Array.isArray(FORM.fields)) ? FORM.fields : [];
const ALLOW_ADULT = !!(FORM && FORM.allow_adult);
const ADULT_AGE = (FORM && FORM.adult_age) || 18;
const fieldDef = (key) => FORM_FIELDS.find(f => f.key === key) || null;
// Is a field on the form? Without a schema, every field of today's form is.
const fOn = (key) => !FORM || !!fieldDef(key);
const fReq = (key) => { const f = fieldDef(key); return !!(f && f.required); };
// The hard-coded inputs and the request keys they fill
const PARAM_STATE = {
    first_name: 'firstName', last_name: 'lastName', birth_date: 'birthDate', grade_as_sept: 'gradeAsSept',
    school_hours: 'schoolHours', physical_limitations: 'physicalLimitations', referred_by: 'referredBy',
    previous_training: 'previousTraining', email: 'email', street: 'street', city: 'city', state: 'state', zip: 'zip',
    home_phone: 'homePhone', self_phone: 'selfPhone', parent1_name: 'parent1Name', parent1_work: 'parent1Work',
    parent1_cell: 'parent1Cell', parent2_name: 'parent2Name', parent2_email: 'parent2Email', parent2_work: 'parent2Work', parent2_cell: 'parent2Cell',
};
const forAudience = (f, audience) => f.audience === 'both' || f.audience === audience;
const blankVal = (f, v) => {
    if (v === undefined || v === null) return true;
    if (f.type === 'multi') return !Array.isArray(v) || v.length === 0;
    if (f.type === 'yesno_details') return !v || (v.answer !== 'yes' && v.answer !== 'no');
    if (f.type === 'consent') return !v;
    return String(v).trim() === '';
};
const answerOf = (fields, key) => {
    const f = fieldDef(key);
    if (f && f.storage === 'column') return fields[PARAM_STATE[f.param]];
    return (fields.answers || {})[key];
};
// Conditions: [{ field, equals }] or [{ field, in: [...] }]; all must hold
function conditionsMet(f, fields) {
    return (f.conditions || []).every(c => {
        if (!c) return true;
        // 2.3.0: age conditions from the birth date
        if ('age_under' in c || 'age_at_least' in c) {
            const a = calcAge(fields.birthDate);
            if (a === null) return false;
            if ('age_under' in c && a >= c.age_under) return false;
            if ('age_at_least' in c && a < c.age_at_least) return false;
            return true;
        }
        if (!c.field) return true;
        let v = answerOf(fields, c.field);
        if (v && typeof v === 'object' && !Array.isArray(v) && 'answer' in v) v = v.answer;
        if ('equals' in c) return Array.isArray(v) ? v.map(String).includes(String(c.equals)) : String(v ?? '') === String(c.equals);
        if (Array.isArray(c.in)) return c.in.map(String).includes(String(v ?? ''));
        return true;
    });
}
// Required questions still empty on these steps: a list of labels. columnsOnly = the hard-coded inputs only.
function missingFields(fields, audience, steps, columnsOnly, skip) {
    return FORM_FIELDS.filter(f => steps.includes(f.step) && !(skip || []).includes(f.key) && forAudience(f, audience) && f.required
        && (!columnsOnly || (f.storage === 'column' && !CORE_KEYS.includes(f.key)))
        && conditionsMet(f, fields) && blankVal(f, answerOf(fields, f.key))).map(f => f.label);
}
const CORE_KEYS = ['first_name', 'last_name', 'birth_date', 'email', 'parent1_name', 'parent1_cell', 'self_phone'];
const digitsOk = (v) => !v || String(v).replace(/\D/g, '').length >= 7;

// ─── Cloudflare Turnstile (1.16.0) ─────────────────────────────────
// public/js/turnstile.js is on the page only when Settings › Spam Protection has both keys.
// Checked when used, not when this file loads: the scripts in the footer can come in either order.
const tsOn = () => !!(window.SentryTurnstile && window.SentryTurnstile.enabled);
function TurnstileBox({ onToken, resetKey }) {
    const ref = React.useRef(null);
    const box = React.useRef(null);
    useEffect(() => {
        if (!tsOn()) return;
        box.current = window.SentryTurnstile.mount(ref.current, onToken);
        return () => { if (box.current) box.current.remove(); box.current = null; onToken(''); };
    }, []);
    useEffect(() => { if (resetKey && box.current) box.current.reset(); }, [resetKey]);
    if (!tsOn()) return null;
    return <div ref={ref} style={{ margin: "4px 0 18px" }} />;
}
// The page address's query (?family=...)
const URLQ = new URLSearchParams(window.location.search);

// ─── Helpers ────────────────────────────────────────────────────────
function calcAge(birthDate) {
    const today = new Date();
    const birth = new Date(birthDate);
    if (isNaN(birth)) return null;
    let age = today.getFullYear() - birth.getFullYear();
    const m = today.getMonth() - birth.getMonth();
    if (m < 0 || (m === 0 && today.getDate() < birth.getDate())) age--;
    return age >= 0 ? age : null;
}

const DAYS_ORDER = ["Sunday", "Monday", "Tuesday", "Wednesday", "Thursday", "Friday", "Saturday"];
const CATEGORY_COLORS = {
    "Creative Movement": "#C06098", "Pre-Ballet": "#9B7AB8", "Hip Hop": "#4DAF9E",
    "Jazz/Tap": "#D49A3C", "Jazz": "#CC7050", "Tap": "#5A9DBF",
    "Contemporary": "#7A9A5E", "Ballet": "#B580B5", "Pointe": "#8E7AB8",
};

function formatTime(timeStr) {
    if (!timeStr) return '';
    const [h, m] = timeStr.split(':').map(Number);
    const ampm = h >= 12 ? 'PM' : 'AM';
    const h12 = h === 0 ? 12 : h > 12 ? h - 12 : h;
    return `${h12}:${String(m).padStart(2, '0')} ${ampm}`;
}

// ─── Shared sub-components ──────────────────────────────────────────
function Field({ label, required, children, htmlFor }) {
    // 1.10.6: link the label to its box (screen readers), when the field holds a single input, select or textarea
    const autoId = React.useId();
    const single = React.Children.count(children) === 1 && React.isValidElement(children) && ['input', 'select', 'textarea'].includes(children.type);
    const forId = htmlFor || (single ? (children.props.id || autoId) : undefined);   // 2.1.0: htmlFor for registry inputs
    if (single && !children.props.id) children = React.cloneElement(children, { id: autoId });
    return (
        <div style={{ marginBottom: 16 }}>
            <label htmlFor={forId} style={{ display: "block", fontSize: 13, fontWeight: 600, color: "#555", marginBottom: 6, textTransform: "uppercase", letterSpacing: 0.5 }}>
                {label}{required && <span style={{ color: "var(--wp--preset--color--primary, #7C3AED)" }}> *</span>}
            </label>
            {children}
        </div>
    );
}
function ReviewItem({ label, value }) {
    return (
        <div style={{ display: "flex", flexDirection: "column" }}>
            <span style={{ fontSize: 12, color: "#666", textTransform: "uppercase", letterSpacing: 0.5 }}>{label}</span>
            <span style={{ fontSize: 14, fontWeight: 500 }}>{value}</span>
        </div>
    );
}
function SpotsBadge({ enrolled, capacity }) {
    const spots = capacity - enrolled;
    const isFull = spots <= 0;
    const isLow = spots > 0 && spots <= 3;
    let bg, color, text;
    if (isFull) { bg = "#FFEBEE"; color = "#C62828"; text = "CLASS FULL"; }
    else if (isLow) { bg = "#FFF3E0"; color = "#E65100"; text = `${spots} spot${spots !== 1 ? "s" : ""} left`; }
    else { bg = "#E8F5E9"; color = "#2E7D32"; text = `${spots} spots left`; }
    return <span style={{ display: "inline-block", padding: "2px 8px", borderRadius: 10, fontSize: 12, fontWeight: 700, background: bg, color, whiteSpace: "nowrap" }}>{text}</span>;
}

const inputStyle = { width: "100%", padding: "12px 14px", border: "1px solid #ddd", borderRadius: 8, fontSize: 15, fontFamily: "'Lexend', sans-serif", outline: "none", boxSizing: "border-box" };

// ─── Questions drawn from the field registry (2.1.0) ───────────────
// Renders the answer-storage fields of the given steps (emergency contact, and any studio-type pack).
function SchemaInput({ f, value, onChange, id }) {
    const opts = f.options || [];
    switch (f.type) {
        case 'textarea':
            return <textarea id={id} style={{ ...inputStyle, minHeight: 70 }} value={value || ''} placeholder={f.placeholder || ''} onChange={(e) => onChange(e.target.value)} />;
        case 'select':
            return <select id={id} style={inputStyle} value={value || ''} onChange={(e) => onChange(e.target.value)}><option value="">Choose…</option>{opts.map(o => <option key={o.value} value={o.value}>{o.label}</option>)}</select>;
        case 'multi': {
            const cur = Array.isArray(value) ? value : [];
            return <div style={{ display: "flex", flexWrap: "wrap", gap: "6px 16px" }}>{opts.map(o => (
                <label key={o.value} style={{ display: "flex", gap: 6, alignItems: "center", fontSize: 14, cursor: "pointer" }}>
                    <input type="checkbox" checked={cur.includes(o.value)} onChange={(e) => onChange(e.target.checked ? [...cur, o.value] : cur.filter(x => x !== o.value))} /> {o.label}
                </label>))}</div>;
        }
        case 'yesno_details': {
            const v = value || {};
            return <div>
                <div style={{ display: "flex", gap: 18, marginBottom: 8 }}>{['yes', 'no'].map(a => (
                    <label key={a} style={{ display: "flex", gap: 6, alignItems: "center", fontSize: 14, cursor: "pointer" }}>
                        <input type="radio" checked={v.answer === a} onChange={() => onChange({ ...v, answer: a })} /> {a === 'yes' ? 'Yes' : 'No'}
                    </label>))}</div>
                {v.answer === 'yes' && <textarea style={{ ...inputStyle, minHeight: 60 }} value={v.details || ''} placeholder="Please give details" onChange={(e) => onChange({ ...v, details: e.target.value })} />}
            </div>;
        }
        case 'consent':
            return <label style={{ display: "flex", gap: 10, alignItems: "flex-start", fontSize: 14, cursor: "pointer" }}><input type="checkbox" checked={!!value} onChange={(e) => onChange(e.target.checked)} style={{ marginTop: 3 }} /><span>{f.help || f.label}</span></label>;
        default: {
            const t = { date: 'date', number: 'number', email: 'email', tel: 'tel' }[f.type] || 'text';
            return <input id={id} style={inputStyle} type={t} value={value || ''} min={f.min} max={t === 'number' ? f.max : undefined} placeholder={f.placeholder || ''} onChange={(e) => onChange(e.target.value)} />;
        }
    }
}
function SchemaFields({ steps, audience, fields, setAnswer, title, note }) {
    const list = FORM_FIELDS.filter(f => f.storage === 'answer' && steps.includes(f.step) && forAudience(f, audience) && conditionsMet(f, fields));
    if (!list.length) return null;
    const answers = fields.answers || {};
    return (
        <div>
            {title && <><div style={{ borderTop: "1px solid #eee", margin: "16px 0" }} /><h3 style={{ fontSize: 16, fontWeight: 700, color: "var(--wp--preset--color--primary, #7C3AED)", marginBottom: 4 }}>{title}</h3></>}
            {note && <p style={{ fontSize: 13, color: "#666", margin: "0 0 12px" }}>{note}</p>}
            {title && steps.includes('emergency') && <p style={{ fontSize: 13, color: "#666", margin: "0 0 12px" }}>Someone we can call if we cannot reach {audience === 'adult' ? 'you' : 'the parents above'}.</p>}
            <div className="sentry-field-grid-2">
                {list.map(f => (
                    <Field key={f.key} label={f.type === 'consent' && !f.help ? '' : f.label} required={f.required && !(f.type === 'consent' && !f.help)} htmlFor={['text', 'textarea', 'select', 'date', 'number', 'email', 'tel'].includes(f.type) ? 'sentry-f-' + f.key : undefined}>
                        <SchemaInput f={f} id={'sentry-f-' + f.key} value={answers[f.key]} onChange={(v) => setAnswer(f.key, v)} />
                    </Field>
                ))}
            </div>
        </div>
    );
}

// ─── Who is being registered (2.1.0) ───────────────────────────────
function WhoChoice({ value, onChange }) {
    const opt = (v, title, sub) => (
        <label style={{ flex: 1, minWidth: 200, display: "flex", gap: 10, alignItems: "flex-start", padding: "14px 16px", borderRadius: 8, cursor: "pointer", border: value === v ? "2px solid var(--wp--preset--color--primary, #7C3AED)" : "1px solid #ddd", background: value === v ? "#F7F2FF" : "#fff" }}>
            <input type="radio" name="sentry-who" checked={value === v} onChange={() => onChange(v)} style={{ marginTop: 3, accentColor: "var(--wp--preset--color--primary, #7C3AED)" }} />
            <span><strong style={{ display: "block", fontSize: 15 }}>{title}</strong><span style={{ fontSize: 13, color: "#666" }}>{sub}</span></span>
        </label>
    );
    return (
        <div style={{ marginBottom: 20 }}>
            <div style={{ fontSize: 13, fontWeight: 600, color: "#555", marginBottom: 8, textTransform: "uppercase", letterSpacing: 0.5 }}>Who are you registering?<span style={{ color: "var(--wp--preset--color--primary, #7C3AED)" }}> *</span></div>
            <div style={{ display: "flex", gap: 12, flexWrap: "wrap" }}>
                {opt('child', 'My child', 'A parent or guardian registering a child')}
                {opt('adult', `Myself (${ADULT_AGE} or older)`, 'An adult registering for their own classes')}
            </div>
        </div>
    );
}
const btnPrimary = (enabled) => ({ background: "var(--wp--preset--color--primary, #7C3AED)", color: "#fff", border: "none", borderRadius: 8, padding: "14px 32px", fontSize: 14, fontWeight: 700, cursor: enabled ? "pointer" : "not-allowed", fontFamily: "'Lexend', sans-serif", opacity: enabled ? 1 : 0.4, letterSpacing: 0.3 });
const btnBack = { background: "none", border: "1px solid #D0CCD0", color: "#666", borderRadius: 8, padding: "14px 24px", fontSize: 14, fontWeight: 600, cursor: "pointer", fontFamily: "'Lexend', sans-serif" };
const editBtnStyle = { background: "none", border: "1px solid var(--wp--preset--color--primary, #7C3AED)", color: "var(--wp--preset--color--primary, #7C3AED)", borderRadius: 6, padding: "4px 12px", fontSize: 12, cursor: "pointer", fontWeight: 600, fontFamily: "'Lexend', sans-serif" };

// ─── Progress Bar ───────────────────────────────────────────────────
function ProgressBar({ steps, currentStep }) {
    return (
        <div style={{ padding: "20px 20px 16px", overflowX: "auto" }}>
            <div style={{ display: "flex", alignItems: "flex-start", justifyContent: "center", maxWidth: "none", margin: "0 auto" }}>
                {steps.map((label, i) => {
                    const sn = i + 1, active = currentStep === sn, done = currentStep > sn;
                    return (
                        <div key={i} style={{ display: "flex", flexDirection: "column", alignItems: "center", position: "relative", flex: 1, minWidth: 70 }}>
                            <div style={{ width: 32, height: 32, borderRadius: "50%", display: "flex", alignItems: "center", justifyContent: "center", fontSize: 13, fontWeight: 700, position: "relative", zIndex: 2, background: done ? "#4CAF50" : active ? "var(--wp--preset--color--primary, #7C3AED)" : "#ddd", color: done || active ? "#fff" : "#999" }}>{done ? "✓" : sn}</div>
                            <div style={{ fontSize: 12, lineHeight: 1.3, marginTop: 6, padding: "0 4px", textAlign: "center", color: active ? "var(--wp--preset--color--primary, #7C3AED)" : done ? "#2E7D32" : "#6B7280", fontWeight: active ? 700 : 400 }}>{label}</div>
                            {i < steps.length - 1 && <div style={{ position: "absolute", top: 16, left: "calc(50% + 20px)", width: "calc(100% - 40px)", height: 2, zIndex: 1, background: done ? "#4CAF50" : "#E0DADE" }} />}
                        </div>
                    );
                })}
            </div>
        </div>
    );
}

// ─── Student Info Step (shared by both forms) ────────────────────────
function DancerInfoStep({ fields, setField, age, singleName, onNext, canProceed, audience, askWho, schema }) {
    // 2.1.0: audience 'adult' = an adult registering themselves (no school or parent questions);
    // askWho shows "Who are you registering?" first; schema renders registry questions for this step.
    const adult = audience === 'adult';
    const setAnswer = (k, v) => setField('answers', { ...(fields.answers || {}), [k]: v });
    const chosen = !askWho || !!audience;
    const under = adult && age !== null && age < ADULT_AGE;
    const who = fields.firstName || fields.dancerName?.split(' ')[0] || SL;
    return (
        <div className="sentry-step-card">
            <h2 style={{ fontSize: 22, fontWeight: 700, marginBottom: 24, display: "flex", alignItems: "center", gap: 10 }}><span style={{ fontSize: 24 }}>👤</span> {adult ? "About You" : singleName ? `${SL} Information` : `Tell Us About the ${SL}`}</h2>

            {askWho && <WhoChoice value={audience} onChange={(v) => setField('registering', v)} />}

            {chosen && <>
            {singleName ? (
                <Field label={`${SL} Name`} required><input style={inputStyle} value={fields.dancerName || ''} onChange={(e) => setField('dancerName', e.target.value)} placeholder={`${SL}'s full name`} /></Field>
            ) : (
                <div className="sentry-field-grid-2"><Field label="First Name" required><input style={inputStyle} value={fields.firstName || ''} onChange={(e) => setField('firstName', e.target.value)} placeholder={adult ? "Your first name" : `${SL}'s first name`} /></Field><Field label="Last Name" required><input style={inputStyle} value={fields.lastName || ''} onChange={(e) => setField('lastName', e.target.value)} placeholder={adult ? "Your last name" : `${SL}'s last name`} /></Field></div>
            )}

            <div className="sentry-field-grid-2">
                <Field label="Birth Date" required><input style={inputStyle} type="date" value={fields.birthDate || ''} onChange={(e) => setField('birthDate', e.target.value)} /></Field>
                <Field label="Age">
                    <div style={{ padding: "12px 14px", border: "1px solid #ddd", borderRadius: 8, background: "#FAFAFA", minHeight: 20 }}>
                        {age !== null ? (<div style={{ display: "flex", alignItems: "center", gap: 10 }}><span style={{ background: "var(--wp--preset--color--primary, #7C3AED)", color: "#fff", borderRadius: 6, padding: "2px 12px", fontSize: 18, fontWeight: 700 }}>{age}</span><span style={{ color: "#666", fontSize: 13 }}>auto-calculated</span></div>) : <span style={{ color: "#767676", fontSize: 14, fontStyle: "italic" }}>Enter birth date</span>}
                    </div>
                </Field>
            </div>

            {under && (
                <div role="alert" style={{ background: "#FFEBEE", border: "1px solid #FFCDD2", borderRadius: 8, padding: "12px 16px", marginBottom: 20, fontSize: 14, color: "#C62828" }}>
                    Adults registering themselves must be {ADULT_AGE} or older. To register someone younger, choose <strong>My child</strong> above and a parent or guardian fills in the form.
                </div>
            )}
            {age !== null && !under && (
                <div style={{ background: "linear-gradient(135deg, #F0FFF0 0%, #E8FFE8 100%)", border: "1px solid #B8E6B8", borderRadius: 8, padding: "12px 16px", marginBottom: 20, display: "flex", alignItems: "center", gap: 10, fontSize: 14, color: "#2D6B2D" }}>
                    <div style={{ background: "#4CAF50", color: "#fff", borderRadius: "50%", width: 22, height: 22, display: "flex", alignItems: "center", justifyContent: "center", fontSize: 12, flexShrink: 0 }}>✓</div>
                    <span>{adult ? <>You are <strong>{age} years old</strong></> : <><strong>{who}</strong> is <strong>{age} years old</strong></>}</span>
                </div>
            )}

            {!adult && (fOn('grade_as_sept') || fOn('school_hours')) && (
                <div className="sentry-field-grid-2">
                    {fOn('grade_as_sept') && <Field label="Grade as of September" required={fReq('grade_as_sept')}><input style={inputStyle} value={fields.gradeAsSept || ''} onChange={(e) => setField('gradeAsSept', e.target.value)} placeholder="e.g. 3rd" /></Field>}
                    {fOn('school_hours') && <Field label="School Hours" required={fReq('school_hours')}><input style={inputStyle} value={fields.schoolHours || ''} onChange={(e) => setField('schoolHours', e.target.value)} placeholder="e.g. 8:00 AM – 3:00 PM" /></Field>}
                </div>
            )}
            {fOn('physical_limitations') && <Field label="Physical Limitations" required={fReq('physical_limitations')}><input style={inputStyle} value={fields.physicalLimitations || ''} onChange={(e) => setField('physicalLimitations', e.target.value)} placeholder="Any physical limitations we should know about" /></Field>}

            {!singleName && (fOn('referred_by') || fOn('previous_training')) && (
                <div className="sentry-field-grid-2">
                    {fOn('referred_by') && <Field label="Referred By" required={fReq('referred_by')}><input style={inputStyle} value={fields.referredBy || ''} onChange={(e) => setField('referredBy', e.target.value)} /></Field>}
                    {fOn('previous_training') && <Field label={LABELS.training || "Previous Training"} required={fReq('previous_training')}><input style={inputStyle} value={fields.previousTraining || ''} onChange={(e) => setField('previousTraining', e.target.value)} /></Field>}
                </div>
            )}

            {schema && <SchemaFields steps={['student', 'details']} audience={audience || 'child'} fields={fields} setAnswer={setAnswer} />}
            {schema && <SchemaFields steps={['health']} audience={audience || 'child'} fields={fields} setAnswer={setAnswer} title="Health and Safety" note={CONFIG.health_note || "Private: only the studio's staff and the instructors who need it see these answers."} />}
            </>}

            <div className="sentry-step-nav"><div /><button style={btnPrimary(canProceed)} disabled={!canProceed} onClick={onNext}>Continue →</button></div>
        </div>
    );
}

// ─── Contact Info Step (shared) ─────────────────────────────────────
// 2.4.8: when an add-on asks (Studio Sentry Pro's attendance: sms_consent_minor), the box is required for each parent
// of a student under 18 who gives a cell number, uses the add-on's wording, and offers late-arrival texts.
const smsRequiredFor = (fields, aud) => !!CONFIG.sms_consent_minor && aud !== 'adult' && (() => { const a = calcAge(fields.birthDate); return a === null || a < 18; })();
function SmsBox({ checked, onChange, required, late, onLate, child }) {
    const box = { display: "flex", alignItems: "flex-start", gap: 10, padding: "12px 16px", background: "#FAF7FB", border: `1px solid ${required && !checked ? "#E8A0A0" : "#E8E0F0"}`, borderRadius: 8, cursor: "pointer", marginTop: 8, marginBottom: 16 };
    const tick = { marginTop: 3, width: 18, height: 18, accentColor: "var(--wp--preset--color--primary, #7C3AED)", flexShrink: 0, cursor: "pointer" };
    const wording = CONFIG.sms_wording || 'Yes, you may contact me regarding studio events via text/SMS at this number';
    return (
        <>
        <label style={{ ...box, marginBottom: required && checked && CONFIG.sms_late_wording ? 6 : 16 }}>
            <input type="checkbox" checked={!!checked} onChange={(e) => onChange(e.target.checked)} required={!!required} style={tick} />
            <span style={{ fontSize: 13, color: "#555", lineHeight: 1.4 }}>💬 {wording}{required && <><br /><strong style={{ color: checked ? "#555" : "#B42318" }}>Required for students under 18, so the studio can reach each parent.</strong></>}</span>
        </label>
        {required && checked && CONFIG.sms_late_wording && <label style={{ ...box, border: "1px solid #E8E0F0", marginTop: 0, background: "#fff" }}>
            <input type="checkbox" checked={!!late} onChange={(e) => onLate(e.target.checked)} style={tick} />
            <span style={{ fontSize: 13, color: "#555", lineHeight: 1.4 }}>⏰ {CONFIG.sms_late_wording.replace('{child}', child || 'my child')} <span style={{ color: "#888" }}>(optional)</span></span>
        </label>}
        </>
    );
}
function ContactInfoStep({ fields, setField, onBack, onNext, canProceed, audience, schema, emergency }) {
    const adult = audience === 'adult';
    const setAnswer = (k, v) => setField('answers', { ...(fields.answers || {}), [k]: v });
    const smsReq = smsRequiredFor(fields, audience || 'child');
    const child = (fields.firstName || '').trim();
    return (
        <div className="sentry-step-card">
            <h2 style={{ fontSize: 22, fontWeight: 700, marginBottom: 24, display: "flex", alignItems: "center", gap: 10 }}><span style={{ fontSize: 24 }}>📱</span> Contact Information</h2>
            <div style={{ background: "#FFF8F0", border: "1px solid #F0DCC8", borderRadius: 8, padding: "10px 14px", fontSize: 13, color: "#8B6914", marginBottom: 20 }}>{STUDIO_NAME} uses email as our primary means of communicating important studio information.</div>

            <Field label="Email Address" required><input style={inputStyle} type="email" value={fields.email || ''} onChange={(e) => setField('email', e.target.value)} placeholder="your@email.com" /></Field>
            {fOn('street') && <Field label="Street Address" required={fReq('street')}><input style={inputStyle} value={fields.street || ''} onChange={(e) => setField('street', e.target.value)} /></Field>}
            {(fOn('city') || fOn('state') || fOn('zip')) && <div className="sentry-field-grid-3">
                {fOn('city') && <Field label="City" required={fReq('city')}><input style={inputStyle} value={fields.city || ''} onChange={(e) => setField('city', e.target.value)} placeholder="" /></Field>}
                {fOn('state') && <Field label="State" required={fReq('state')}><input style={inputStyle} value={fields.state || ''} onChange={(e) => setField('state', e.target.value)} /></Field>}
                {fOn('zip') && <Field label="Zip" required={fReq('zip')}><input style={inputStyle} value={fields.zip || ''} onChange={(e) => setField('zip', e.target.value)} placeholder="06905" /></Field>}
            </div>}
            {fOn('home_phone') && <Field label="Home Phone" required={fReq('home_phone')}><input style={inputStyle} type="tel" value={fields.homePhone || ''} onChange={(e) => setField('homePhone', e.target.value)} /></Field>}

            {adult ? (
                <>
                    <Field label="Your Cell Phone" required><input style={inputStyle} type="tel" value={fields.selfPhone || ''} onChange={(e) => setField('selfPhone', e.target.value)} /></Field>
                    {fields.selfPhone && <SmsBox checked={fields.parent1Sms} onChange={(v) => setField('parent1Sms', v)} />}
                </>
            ) : (
                <>
                    <div style={{ borderTop: "1px solid #eee", margin: "16px 0" }} />
                    <h3 style={{ fontSize: 16, fontWeight: 700, color: "var(--wp--preset--color--primary, #7C3AED)", marginBottom: 12 }}>Parent / Guardian 1</h3>
                    <Field label="Name" required><input style={inputStyle} value={fields.parent1Name || ''} onChange={(e) => setField('parent1Name', e.target.value)} /></Field>
                    <div className="sentry-field-grid-2">
                        {fOn('parent1_work') && <Field label="Work Phone" required={fReq('parent1_work')}><input style={inputStyle} type="tel" value={fields.parent1Work || ''} onChange={(e) => setField('parent1Work', e.target.value)} /></Field>}
                        <Field label="Cell Phone" required><input style={inputStyle} type="tel" value={fields.parent1Cell || ''} onChange={(e) => setField('parent1Cell', e.target.value)} /></Field>
                    </div>
                    {fields.parent1Cell && <SmsBox checked={fields.parent1Sms} onChange={(v) => setField('parent1Sms', v)} required={smsReq} late={fields.parent1Late} onLate={(v) => setField('parent1Late', v)} child={child} />}

                    {(fOn('parent2_name') || fOn('parent2_email') || fOn('parent2_cell') || fOn('parent2_work')) && <>
                        <div style={{ borderTop: "1px solid #eee", margin: "16px 0" }} />
                        <h3 style={{ fontSize: 16, fontWeight: 700, color: "var(--wp--preset--color--primary, #7C3AED)", marginBottom: 12 }}>Parent / Guardian 2 {!fReq('parent2_name') && <span style={{ fontWeight: 400, fontSize: 13, color: "#6b6b6b" }}>(optional)</span>}</h3>
                        {fOn('parent2_name') && <Field label="Name" required={fReq('parent2_name')}><input style={inputStyle} value={fields.parent2Name || ''} onChange={(e) => setField('parent2Name', e.target.value)} /></Field>}
                        {fOn('parent2_email') && <Field label="Email Address" required={fReq('parent2_email')}><input style={inputStyle} type="email" value={fields.parent2Email || ''} onChange={(e) => setField('parent2Email', e.target.value)} placeholder="Gets the studio's emails too" /></Field>}
                        <div className="sentry-field-grid-2">
                            {fOn('parent2_work') && <Field label="Work Phone" required={fReq('parent2_work')}><input style={inputStyle} type="tel" value={fields.parent2Work || ''} onChange={(e) => setField('parent2Work', e.target.value)} /></Field>}
                            {fOn('parent2_cell') && <Field label="Cell Phone" required={fReq('parent2_cell')}><input style={inputStyle} type="tel" value={fields.parent2Cell || ''} onChange={(e) => setField('parent2Cell', e.target.value)} /></Field>}
                        </div>
                        {fields.parent2Cell && <SmsBox checked={fields.parent2Sms} onChange={(v) => setField('parent2Sms', v)} required={smsReq} late={fields.parent2Late} onLate={(v) => setField('parent2Late', v)} child={child} />}
                    </>}
                </>
            )}

            {schema && <SchemaFields steps={['contact']} audience={audience || 'child'} fields={fields} setAnswer={setAnswer} />}
            {(schema || emergency) && <SchemaFields steps={['emergency']} audience={audience || 'child'} fields={fields} setAnswer={setAnswer} title="Emergency Contact" />}
            {schema && <SchemaFields steps={['consent']} audience={audience || 'child'} fields={fields} setAnswer={setAnswer} title="Permissions" />}

            <div className="sentry-step-nav"><button style={btnBack} onClick={onBack}>← Back</button><button style={btnPrimary(canProceed)} disabled={!canProceed} onClick={onNext}>Continue →</button></div>
        </div>
    );
}

// ─── Waiver text ────────────────────────────────────────────────────
// From Studio Sentry › Settings › Registration Waiver (studio name and website already filled in)
const WAIVER_TITLE = CONFIG.waiver_title || 'Acknowledgment & Release';
const WAIVER_TEXT = CONFIG.waiver_text || '';
// 1.14.0: release forms the studio asks families to accept at the end of registration (Studio Documents)
const DOCS = Array.isArray(CONFIG.documents) ? CONFIG.documents : [];
const docsReady = (agreed) => DOCS.every(d => !d.required || agreed.includes(d.id));
function DocsAgree({ agreed, setAgreed }) {
    if (!DOCS.length) return null;
    const toggle = (id) => setAgreed(prev => prev.includes(id) ? prev.filter(x => x !== id) : [...prev, id]);
    return (
        <div style={{ background: "#F9F9F9", border: "1px solid #e0e0e0", borderRadius: 8, padding: 20, marginBottom: 20 }}>
            <h4 style={{ fontSize: 15, fontWeight: 700, marginBottom: 10 }}>Studio forms</h4>
            {DOCS.map(d => (
                <label key={d.id} style={{ display: "flex", gap: 10, alignItems: "flex-start", fontSize: 14, lineHeight: 1.5, marginBottom: 8, cursor: "pointer" }}>
                    <input type="checkbox" checked={agreed.includes(d.id)} onChange={() => toggle(d.id)} style={{ marginTop: 4 }} />
                    <span>I have read and agree to the {d.url ? <a href={d.url} target="_blank" rel="noopener" style={{ color: "var(--wp--preset--color--primary, #7C3AED)", fontWeight: 600 }}>{d.title}</a> : <strong>{d.title}</strong>}{d.required ? <span style={{ color: "#B4234C" }}> *</span> : <span style={{ color: "#666" }}> (optional)</span>}</span>
                </label>
            ))}
        </div>
    );
}


// ═════════════════════════════════════════════════════════════════════
//  ADD-ONS (2.4.1)
// ═════════════════════════════════════════════════════════════════════
// The form's parts, for other plugins' scripts that load after this one (Studio Sentry Pro's pre-registration
// and wait list). They add views for other modes, boxes above the registration form and notes on the closed page.
// The details a family's record gives back (the portal's prefill, an add-on's lookup) as the form's fields.
const fieldsFromData = (data) => ({
    registering: data.registering || 'child',
    firstName: data.first_name || '', lastName: data.last_name || '', birthDate: data.birth_date || '',
    gradeAsSept: data.grade_as_sept || '', schoolHours: data.school_hours || '', physicalLimitations: data.physical_limitations || '',
    referredBy: data.referred_by || '', previousTraining: data.previous_training || '',
    email: data.email || '', street: data.street || '', city: data.city || '', state: data.state || '', zip: data.zip || '',
    homePhone: data.home_phone || '', parent1Name: data.parent1_name || '', parent1Work: data.parent1_work || '',
    parent1Cell: data.parent1_cell || '', parent1Sms: data.parent1_sms || false, parent2Name: data.parent2_name || '',
    parent2Email: data.parent2_email || '', parent2Work: data.parent2_work || '', parent2Cell: data.parent2_cell || '',
    parent2Sms: data.parent2_sms || false, answers: data.answers || {},
});
const ADDONS = window.SentryRegister = {
    React, API, CONFIG, URLQ, SEASON_MODE, SEASON_LABEL, STUDIO_PHONE, STUDIO_EMAIL, STUDIO_NAME, TODAY, SL, sl,
    DAYS_ORDER, WAIVER_TITLE, WAIVER_TEXT, calcAge, formatTime, missingFields, tsOn, docsReady, fieldsFromData,
    Field, ReviewItem, ProgressBar, DancerInfoStep, ContactInfoStep, TurnstileBox, DocsAgree, SpotsBadge,
    inputStyle, btnPrimary, btnBack, editBtnStyle,
    views: {},        // { mode: Component }: a whole view, for a mode this plugin does not have
    formTop: [],      // Components shown above the registration form; each gets { form } (fill, setExtra, ...)
    closedNotes: [],  // Components shown above "Registration is currently closed"
    closedLines: [],  // Components shown inside its message, before the registration dates
    reviewBoxes: [],  // Components shown on the review step, above the waiver; each gets { form, sessions, classes }
};

// ═════════════════════════════════════════════════════════════════════
//  FULL REGISTRATION FORM
// ═════════════════════════════════════════════════════════════════════
function FullRegistrationForm() {
    const [step, setStep] = useState(1);
    const [classes, setClasses] = useState([]);
    const [loading, setLoading] = useState(true);
    const [submitting, setSubmitting] = useState(false);
    const [tsToken, setTsToken] = useState('');
    const [tsReset, setTsReset] = useState(0);
    const [agreedDocs, setAgreedDocs] = useState([]);
    const [submitted, setSubmitted] = useState(false);
    const [error, setError] = useState('');
    const [submitResult, setSubmitResult] = useState(null);

    const [fields, setFields] = useState({ state: '' });
    const setField = (key, val) => setFields(prev => ({ ...prev, [key]: val }));

    const [selectedSessions, setSelectedSessions] = useState([]);
    const [filterDay, setFilterDay] = useState("All");
    const [filterCategory, setFilterCategory] = useState("All");

    // 2.4.1: what add-ons (SentryRegister.formTop) can do on this form: fill in the family's details, add request
    // fields, let a full class be chosen, tag a class and show a note. Studio Sentry Pro's lookups use it.
    const [note, setNote] = useState('');
    const [extra, setExtra] = useState({});
    const [allowFull, setAllowFull] = useState([]);
    const [sessionTags, setSessionTags] = useState({});
    // An add-on can hold back the Submit button until its own part of the form is filled in (setBlocked(key, true)).
    const [blocks, setBlocks] = useState({});
    const addonsReady = Object.values(blocks).every(b => !b);
    const formKit = {
        fill: (data) => setFields(fieldsFromData(data)),
        setStep, setError, setNote, setSelectedSessions, setAllowFull, setSessionTags,
        setExtra: (obj) => setExtra(prev => ({ ...prev, ...obj })),
        setBlocked: (key, on) => setBlocks(prev => (!!prev[key] === !!on ? prev : { ...prev, [key]: !!on })),
    };
    // 2.4.1: opened from a family's Parent Portal (Studio Sentry Platform) with ?family=TOKEN: the family's details
    // (and, for "Add a class", the student's) are filled in. The site answers through the sentry_register_prefill filter.
    useEffect(() => {
        const fam = URLQ.get('family');
        if (!fam) return;
        API.post('prefill', { token: fam }).then(data => {
            setFields(fieldsFromData(data));
            if (data.note) setNote(data.note);
            setStep(data.first_name && data.birth_date ? 3 : 1);
        }).catch(err => setError(err.message || 'This link has expired. Please open it again from the Parent Portal.'));
    }, []);

    const age = useMemo(() => calcAge(fields.birthDate), [fields.birthDate]);
    const atMax = selectedSessions.length >= MAX_CLASSES;

    // Scroll to top of the form whenever the step changes (1.10.6: not on first load, which moved the page)
    const firstStep = React.useRef(true);
    useEffect(() => {
        if (firstStep.current) { firstStep.current = false; return; }
        requestAnimationFrame(() => {
            const el = document.getElementById('sentry-register-app');
            const headerOffset = 90; // clear the sticky header
            let top = 0;
            if (el) {
                const rect = el.getBoundingClientRect();
                top = rect.top + window.pageYOffset - headerOffset;
                if (top < 0) top = 0;
            }
            window.scrollTo({ top: top, behavior: 'smooth' });
        });
    }, [step]);

    // Fetch classes from API
    useEffect(() => {
        API.get('schedule').then(data => {
            // Transform API data to match our format
            const transformed = data.map(s => ({
                sessionId: s.id,
                title: s.title + (s.audition_required === '1' || s.audition_required === 1 ? '*' : ''),
                rawTitle: s.title,
                category: s.category || '',
                day: DAYS_ORDER[s.day_of_week] || '',
                dayOfWeek: parseInt(s.day_of_week),
                time: formatTime(s.start_time) + '–' + formatTime(s.end_time),
                ageMin: parseInt(s.age_min) || 0,
                ageMax: isNaN(parseInt(s.age_max)) ? 99 : parseInt(s.age_max),   // 2.1.0: 0 is a real limit (ages 0-99)
                audition: s.audition_required === '1' || s.audition_required === 1,
                capacity: parseInt(s.max_capacity) || 14,
                enrolled: parseInt(s.current_enrolled) || 0,
                classId: parseInt(s.class_id),
                raw: s,                                     // 2.4.1: the row as the site sent it, for add-ons
                level: s.level || '',                       // 2.2.0 (Studio Sentry Pro style library)
                styleName: s.style_name || '',
                styleDef: s.style_definition || '',
                styleColor: s.style_color || '',
            }));
            setClasses(transformed);
            setLoading(false);
        }).catch(err => {
            console.error('Failed to load classes:', err);
            setLoading(false);
        });
    }, []);

    const classifiedClasses = useMemo(() => {
        let list = classes.map(c => ({
            ...c,
            eligible: age !== null ? age >= c.ageMin && age <= c.ageMax : null,
            // An add-on may let the family take a class that shows full (a place held for them).
            isFull: c.enrolled >= c.capacity && !allowFull.includes(c.sessionId),
            tag: sessionTags[c.sessionId] || '',
        }));
        if (filterDay !== "All") list = list.filter(c => c.day === filterDay);
        if (filterCategory !== "All") list = list.filter(c => c.category === filterCategory);
        list.sort((a, b) => {
            if (a.isFull && !b.isFull) return 1;
            if (!a.isFull && b.isFull) return -1;
            if (age !== null) { if (a.eligible && !b.eligible) return -1; if (!a.eligible && b.eligible) return 1; }
            const dd = a.dayOfWeek - b.dayOfWeek;
            return dd !== 0 ? dd : a.time.localeCompare(b.time);
        });
        return list;
    }, [classes, age, filterDay, filterCategory, allowFull, sessionTags]);

    const categories = [...new Set(classes.map(c => c.category))].sort();

    function toggleSession(sessionId) {
        setSelectedSessions(prev => {
            if (prev.includes(sessionId)) return prev.filter(s => s !== sessionId);
            if (prev.length >= MAX_CLASSES) return prev;
            return [...prev, sessionId];
        });
    }

    // 2.1.0: who is being registered ("My child" / "Myself"), and the registry's required questions
    const audience = ALLOW_ADULT ? (fields.registering || '') : 'child';
    const aud = audience || 'child';
    const underAge = aud === 'adult' && age !== null && age < ADULT_AGE;
    const canStep1 = !!audience && fields.firstName && fields.lastName && fields.birthDate && age !== null && !underAge
        && !missingFields(fields, aud, ['student', 'details', 'health']).length;
    const canStep2 = fields.email && (aud === 'adult' ? fields.selfPhone && digitsOk(fields.selfPhone) : fields.parent1Name && fields.parent1Cell)
        && !missingFields(fields, aud, ['contact', 'emergency', 'consent']).length
        && (!smsRequiredFor(fields, aud) || ((!fields.parent1Cell || fields.parent1Sms) && (!fields.parent2Cell || fields.parent2Sms)));
    const canStep3 = selectedSessions.length > 0;
    // A lookup (an add-on) can open the form at the classes: send the family back to anything still missing
    function toReview() {
        setError('');
        if (!canStep1) { setError(`Please finish the ${SL} details first.`); setStep(1); return; }
        if (!canStep2) { setError('Please check the contact details, the emergency contact and the text-message boxes.'); setStep(2); return; }
        setStep(4);
    }

    async function handleSubmit() {
        setSubmitting(true);
        setError('');
        try {
            const res = await API.post('register', {
                first_name: fields.firstName,
                last_name: fields.lastName,
                birth_date: fields.birthDate,
                age,
                grade_as_sept: fields.gradeAsSept || '',
                school_hours: fields.schoolHours || '',
                physical_limitations: fields.physicalLimitations || '',
                referred_by: fields.referredBy || '',
                previous_training: fields.previousTraining || '',
                email: fields.email,
                street: fields.street || '',
                city: fields.city || '',
                state: fields.state || '',
                zip: fields.zip || '',
                home_phone: fields.homePhone || '',
                parent1_name: fields.parent1Name,
                parent1_work: fields.parent1Work || '',
                parent1_cell: fields.parent1Cell,
                parent1_sms: fields.parent1Sms || false,
                parent2_name: fields.parent2Name || '',
                parent2_email: fields.parent2Email || '',
                parent2_work: fields.parent2Work || '',
                parent2_cell: fields.parent2Cell || '',
                parent2_sms: fields.parent2Sms || false,
                parent1_late: !!(fields.parent1Sms && fields.parent1Late),   // 2.4.8: late-arrival texts (Pro attendance)
                parent2_late: !!(fields.parent2Sms && fields.parent2Late),
                registering: aud,                        // 2.1.0
                self_phone: aud === 'adult' ? (fields.selfPhone || '') : '',
                answers: fields.answers || {},
                session_ids: selectedSessions,
                signature_name: fields.sigName,
                agreed_docs: agreedDocs,
                turnstile_token: tsToken,
                ...extra,                                // 2.4.1: fields an add-on adds (SentryRegister.formTop, reviewBoxes)
                return_url: window.location.href.split('#')[0],
            });
            // 1.21.0: payment required -> straight to Stripe Checkout (the place is held 30 minutes)
            // 2.4.7: not when a message comes with it (a saved card the bank declined: say so first)
            if (res && res.payment && res.payment.url && res.payment.required && !res.payment.message) {
                window.location.href = res.payment.url;
                return;
            }
            setSubmitResult(res);
            setSubmitted(true);
        } catch (err) {
            setError(err.message || 'Something went wrong. Please try again.');
            setTsReset(n => n + 1);
        }
        setSubmitting(false);
    }

    if (submitted) {
        const selectedClassInfo = selectedSessions.map(sid => classes.find(c => c.sessionId === sid)).filter(Boolean);
        return (
            <div className="sentry-form-wrap">
                <div className="sentry-step-card" style={{ textAlign: "center" }}>
                    <div style={{ width: 64, height: 64, borderRadius: "50%", background: "#E8F5E9", display: "flex", alignItems: "center", justifyContent: "center", margin: "0 auto 20px", fontSize: 32 }}>✓</div>
                    <h2 style={{ fontSize: 24, fontWeight: 700, marginBottom: 8, color: "#2E7D32" }}>Registration Received!</h2>
                    <p style={{ fontSize: 16, color: "#666", lineHeight: 1.6, maxWidth: 520, margin: "0 auto 16px" }}>
                        We've received the registration for <strong>{fields.firstName} {fields.lastName}</strong>.
                        Your registration is <strong>pending review</strong>. You'll receive a confirmation email at <strong>{fields.email}</strong>.
                    </p>
                    <div style={{ background: "#FAFAFA", border: "1px solid #eee", borderRadius: 8, padding: 16, maxWidth: 480, margin: "0 auto 24px", textAlign: "left" }}>
                        <div style={{ fontSize: 13, fontWeight: 700, color: "#555", marginBottom: 8 }}>Classes Submitted</div>
                        {selectedClassInfo.map(c => (
                            <div key={c.sessionId} style={{ display: "flex", justifyContent: "space-between", padding: "6px 0", borderBottom: "1px solid #f0f0f0", fontSize: 14 }}>
                                <strong>{c.rawTitle}</strong>
                                <span style={{ color: "#666" }}>{c.day} · {c.time}</span>
                            </div>
                        ))}
                    </div>
                    {submitResult && submitResult.payment && submitResult.payment.message && (
                        <div style={submitResult.payment.required
                            ? { background: "#FFF3E0", border: "1px solid #FFCC80", borderRadius: 8, padding: "12px 16px", maxWidth: 480, margin: "0 auto 16px", fontSize: 14, color: "#B23C00" }
                            : { background: "#E8F5E9", border: "1px solid #A5D6A7", borderRadius: 8, padding: "12px 16px", maxWidth: 480, margin: "0 auto 16px", fontSize: 14, color: "#1B5E20" }}>{submitResult.payment.message}</div>
                    )}
                    {submitResult && submitResult.payment && submitResult.payment.url && (
                        <div style={{ background: "#F3E8FF", border: "1px solid #D8B4FE", borderRadius: 10, padding: "18px 20px", maxWidth: 480, margin: "0 auto 20px" }}>
                            <div style={{ fontSize: 15, marginBottom: 12 }}>Amount due: <strong>{submitResult.payment.amount}</strong></div>
                            <a href={submitResult.payment.url} style={{ display: "inline-block", background: "var(--wp--preset--color--primary, #7C3AED)", color: "#fff", padding: "12px 28px", borderRadius: 8, fontWeight: 700, textDecoration: "none" }}>Pay {submitResult.payment.amount} now</a>
                            <div style={{ fontSize: 13, color: "#666", marginTop: 10 }}>Secure payment by Stripe (card, Apple Pay, Google Pay or bank account). You can also pay at the studio.</div>
                        </div>
                    )}
                    {submitResult && submitResult.payment && submitResult.payment.error && (
                        <div style={{ background: "#FFF3E0", border: "1px solid #FFCC80", borderRadius: 8, padding: "12px 16px", maxWidth: 480, margin: "0 auto 16px", fontSize: 13, color: "#B23C00" }}>{submitResult.payment.error}</div>
                    )}
                    {submitResult && submitResult.duplicates && submitResult.duplicates.length > 0 && (
                        <div style={{ background: "#FFF3E0", border: "1px solid #FFCC80", borderRadius: 8, padding: "12px 16px", maxWidth: 480, margin: "0 auto 16px", fontSize: 13, color: "#B23C00" }}>
                            Some classes were skipped because this {sl} was already registered for them.
                        </div>
                    )}
                    <p style={{ fontSize: 14, color: "#666" }}>Questions? Call {STUDIO_PHONE}</p>
                </div>
            </div>
        );
    }

    return (
        <div className="sentry-form-wrap">
            {/* 2.4.1: add-ons' boxes above the form (Studio Sentry Pro: pre-registration and wait list lookups) */}
            {ADDONS.formTop.map((Box, i) => <Box key={i} form={formKit} />)}

            <ProgressBar steps={[`${SL} Info`, "Contact Info", "Select Classes", "Review & Sign"]} currentStep={step} />

            {error && <div style={{ background: "#FFEBEE", border: "1px solid #FFCDD2", borderRadius: 8, padding: "12px 16px", marginBottom: 16, color: "#C62828", fontSize: 14 }}>{error}</div>}
            {note && !error && <div style={{ background: "#E8F5E9", border: "1px solid #C8E6C9", borderRadius: 8, padding: "12px 16px", marginBottom: 16, color: "#2E7D32", fontSize: 14 }}>{note}</div>}

            {step === 1 && <DancerInfoStep fields={fields} setField={setField} age={age} singleName={false} canProceed={canStep1} audience={audience} askWho={ALLOW_ADULT} schema={true} onNext={() => { setError(''); setStep(2); }} />}
            {step === 2 && <ContactInfoStep fields={fields} setField={setField} canProceed={canStep2} audience={aud} schema={true} onBack={() => setStep(1)} onNext={() => { setError(''); setStep(3); }} />}

            {/* STEP 3: Class Selection */}
            {step === 3 && (
                <div className="sentry-step-card">
                    <h2 style={{ fontSize: 22, fontWeight: 700, marginBottom: 24, display: "flex", alignItems: "center", gap: 10 }}>
                        <span style={{ fontSize: 24 }}>📋</span> Select Classes
                        <span style={{ fontSize: 13, fontWeight: 500, color: "#666", marginLeft: "auto" }}>Max {MAX_CLASSES} per registration</span>
                    </h2>

                    {age !== null && (
                        <div style={{ background: "linear-gradient(135deg, #FFF0F6 0%, #FFF8FB 100%)", border: "1px solid #E8C0D8", borderRadius: 8, padding: "12px 16px", marginBottom: 12, fontSize: 14, color: "#7B2056" }}>
                            {aud === 'adult' ? <>You are <strong>{age} years old</strong> — eligible classes are highlighted. Classes outside your age range cannot be selected.</> : <><strong>{fields.firstName}</strong> is <strong>{age} years old</strong> — eligible classes are highlighted. Classes outside {fields.firstName}'s age range cannot be selected.</>}
                        </div>
                    )}
                    {atMax && (
                        <div style={{ background: "#FFF3E0", border: "1px solid #FFCC80", borderRadius: 8, padding: "12px 16px", marginBottom: 12, fontSize: 14, color: "#B23C00", display: "flex", alignItems: "center", gap: 8 }}>
                            <span style={{ fontSize: 18 }}>⚠</span><span>Maximum of <strong>{MAX_CLASSES} classes</strong> reached. Remove a class to select a different one, or call <strong>{STUDIO_PHONE}</strong> for additional registrations.</span>
                        </div>
                    )}
                    <div style={{ fontSize: 13, color: "#666", marginBottom: 16 }}>Classes marked with <strong>*</strong> require a teacher recommendation or audition.</div>

                    {loading ? (
                        <div style={{ textAlign: "center", padding: 40, color: "#666" }}>Loading classes...</div>
                    ) : classes.length === 0 ? (
                        <div style={{ textAlign: "center", padding: 40, color: "#666" }}>No classes are currently available. Please call {STUDIO_PHONE}.</div>
                    ) : (
                        <>
                            <div className="sentry-filter-bar">
                                <div style={{ display: "flex", alignItems: "center", gap: 6 }}><label style={{ fontSize: 13, fontWeight: 600, color: "#666" }}>Day:</label><select style={{ padding: "8px 12px", border: "1px solid #ddd", borderRadius: 6, fontSize: 14, fontFamily: "'Lexend', sans-serif" }} value={filterDay} onChange={(e) => setFilterDay(e.target.value)}><option>All</option>{DAYS_ORDER.slice(1).map(d => <option key={d}>{d}</option>)}</select></div>
                                <div style={{ display: "flex", alignItems: "center", gap: 6 }}><label style={{ fontSize: 13, fontWeight: 600, color: "#666" }}>{STYLE_LABEL}:</label><select style={{ padding: "8px 12px", border: "1px solid #ddd", borderRadius: 6, fontSize: 14, fontFamily: "'Lexend', sans-serif" }} value={filterCategory} onChange={(e) => setFilterCategory(e.target.value)}><option>All</option>{categories.map(c => <option key={c}>{c}</option>)}</select></div>
                                {selectedSessions.length > 0 && <div style={{ marginLeft: "auto", background: "var(--wp--preset--color--primary, #7C3AED)", color: "#fff", borderRadius: 20, padding: "6px 14px", fontSize: 13, fontWeight: 600 }}>{selectedSessions.length} / {MAX_CLASSES} selected</div>}
                            </div>

                            <div style={{ display: "flex", flexDirection: "column", gap: 8, maxHeight: 520, overflowY: "auto", paddingRight: 4 }}>
                                {classifiedClasses.map((c, i) => {
                                    const isSelected = selectedSessions.includes(c.sessionId);
                                    const ageDisabled = age !== null && !c.eligible;
                                    const disabled = ageDisabled || c.isFull || (atMax && !isSelected);
                                    const catColor = c.styleColor || CATEGORY_COLORS[c.category] || "#ccc";
                                    return (
                                        <div key={c.sessionId} onClick={() => !disabled && toggleSession(c.sessionId)} style={{ borderRadius: 8, padding: "14px 16px", border: "1px solid #eee", borderLeft: `4px solid ${c.isFull ? "#ccc" : catColor}`, cursor: disabled ? "not-allowed" : "pointer", opacity: disabled && !isSelected ? (c.isFull ? 0.55 : 0.4) : 1, background: isSelected ? "linear-gradient(135deg, #FFF0F6 0%, #FFFFFF 100%)" : c.isFull ? "#FAFAFA" : disabled ? "#F9F9F9" : "#fff", boxShadow: isSelected ? "0 0 0 2px var(--wp--preset--color--primary, #7C3AED), 0 2px 8px rgba(181,0,107,0.15)" : "0 1px 3px rgba(0,0,0,0.06)", transition: "all 0.15s" }}>
                                            <div className="sentry-class-card-top">
                                                <div style={{ flexShrink: 0 }}><div style={{ width: 22, height: 22, borderRadius: 4, border: `2px solid ${isSelected ? "var(--wp--preset--color--primary, #7C3AED)" : disabled ? "#ddd" : "#ccc"}`, display: "flex", alignItems: "center", justifyContent: "center", background: isSelected ? "var(--wp--preset--color--primary, #7C3AED)" : "#fff" }}>{isSelected && <span style={{ color: "#fff", fontSize: 12 }}>✓</span>}</div></div>
                                                <div style={{ flex: 1, minWidth: 0 }}>
                                                    <div style={{ fontWeight: 600, fontSize: 15, color: c.isFull ? "#999" : "#1A1A1A", textDecoration: c.isFull ? "line-through" : "none" }}>{c.title}</div>
                                                    <div style={{ display: "flex", alignItems: "center", gap: 8, marginTop: 4, flexWrap: "wrap" }}>
                                                        <span style={{ borderRadius: 12, padding: "2px 10px", fontSize: 12, fontWeight: 600, background: catColor + "20", color: catColor }}>{c.category}</span>
                                                        <span style={{ fontSize: 12, color: "#666", fontWeight: 500 }}>{c.ageMax >= 99 ? `Ages ${c.ageMin}+` : `Ages ${c.ageMin === c.ageMax ? c.ageMin : `${c.ageMin}–${c.ageMax}`}`}</span>
                                                        {c.level && <span style={{ fontSize: 12, color: "#666", fontWeight: 500 }}>· {c.level}</span>}
                                                        <SpotsBadge enrolled={c.enrolled} capacity={c.capacity} />
                                                    </div>
                                                </div>
                                                <div className="sentry-class-schedule"><div style={{ fontSize: 13, fontWeight: 600, color: "#444" }}>{c.day}</div><div style={{ fontSize: 12, color: "#666" }}>{c.time}</div></div>
                                            </div>
                                            {/* 2.4.1: what a full class offers comes with its row (full_action / full_note, from another plugin) */}
                                            {c.isFull && (c.raw.full_action && c.raw.full_action.url
                                                ? <div style={{ marginTop: 8, padding: "6px 10px", background: "#F3EEF8", border: "1px solid #D9CCE8", borderRadius: 6, fontSize: 12, color: "#6B4F8A" }}>This class is full. <a href={c.raw.full_action.url} onClick={(e) => e.stopPropagation()} style={{ color: "#6B4F8A", fontWeight: 700 }}>{c.raw.full_action.label} →</a></div>
                                                : <div style={{ marginTop: 8, padding: "6px 10px", background: "#FFEBEE", border: "1px solid #FFCDD2", borderRadius: 6, fontSize: 12, color: "#C62828" }}>This class is full.{c.raw.full_note ? ' ' + c.raw.full_note : ''} Call <strong>{STUDIO_PHONE}</strong> to ask about a place.</div>)}
                                            {c.styleDef && <details onClick={(e) => e.stopPropagation()} style={{ marginTop: 6, fontSize: 12, color: "#555" }}><summary style={{ cursor: "pointer", fontWeight: 600, color: catColor }}>What is {c.styleName || c.category}?</summary><div style={{ marginTop: 4, lineHeight: 1.5 }}>{c.styleDef}</div></details>}
                                            {c.tag && <div style={{ marginTop: 8, padding: "6px 10px", background: "#EEF7EF", border: "1px solid #BFE0C3", borderRadius: 6, fontSize: 12, color: "#1E5B27" }}>{c.tag}</div>}
                                            {ageDisabled && !c.isFull && <div style={{ marginTop: 8, padding: "6px 10px", background: "#FFF3E0", border: "1px solid #FFCC80", borderRadius: 6, fontSize: 12, color: "#B23C00" }}>⚠ Ages {c.ageMin}–{c.ageMax}. {fields.firstName} is {age}.</div>}
                                            {c.audition && !disabled && <div style={{ marginTop: 8, padding: "6px 10px", background: "#FFF8E1", border: "1px solid #FFE082", borderRadius: 6, fontSize: 12, color: "#A15C00" }}>★ Requires teacher recommendation or audition</div>}
                                        </div>
                                    );
                                })}
                            </div>
                        </>
                    )}

                    {selectedSessions.length > 0 && (
                        <div style={{ marginTop: 20, padding: 16, background: "#FAFAFA", borderRadius: 8, border: "1px solid #eee" }}>
                            <h4 style={{ fontSize: 14, fontWeight: 700, color: "var(--wp--preset--color--primary, #7C3AED)", marginBottom: 10 }}>Selected ({selectedSessions.length} / {MAX_CLASSES})</h4>
                            <div style={{ display: "flex", flexDirection: "column", gap: 6 }}>
                                {selectedSessions.map(sid => { const c = classes.find(cl => cl.sessionId === sid); if (!c) return null; return (
                                    <div key={sid} style={{ display: "flex", alignItems: "center", gap: 8, padding: "8px 12px", background: "#fff", border: "1px solid #E8C0D8", borderRadius: 6, fontSize: 14, flexWrap: "wrap" }}>
                                        <span style={{ fontWeight: 500 }}>{c.rawTitle}</span>
                                        <span style={{ fontSize: 12, color: "#666", marginLeft: "auto" }}>{c.day} {c.time}</span>
                                        <button onClick={(e) => { e.stopPropagation(); toggleSession(sid); }} style={{ background: "none", border: "none", color: "var(--wp--preset--color--primary, #7C3AED)", fontSize: 14, cursor: "pointer", padding: "2px 6px", fontWeight: 700 }}>✕</button>
                                    </div>
                                ); })}
                            </div>
                        </div>
                    )}

                    <div className="sentry-step-nav"><button style={btnBack} onClick={() => setStep(2)}>← Back</button><button style={btnPrimary(canStep3)} disabled={!canStep3} onClick={toReview}>Continue to Review →</button></div>
                </div>
            )}

            {/* STEP 4: Review & Sign */}
            {step === 4 && (
                <div className="sentry-step-card">
                    <h2 style={{ fontSize: 22, fontWeight: 700, marginBottom: 24, display: "flex", alignItems: "center", gap: 10 }}><span style={{ fontSize: 24 }}>✍️</span> Review & Sign</h2>
                    <div style={{ display: "flex", flexDirection: "column", gap: 16, marginBottom: 24 }}>
                        <div style={{ border: "1px solid #eee", borderRadius: 8, overflow: "hidden" }}>
                            <div style={{ display: "flex", justifyContent: "space-between", alignItems: "center", padding: "12px 16px", background: "#FAFAFA", fontWeight: 700, fontSize: 14, borderBottom: "1px solid #eee" }}><span>{SL}</span><button onClick={() => setStep(1)} style={editBtnStyle}>Edit</button></div>
                            <div className="sentry-review-grid"><ReviewItem label="Name" value={`${fields.firstName} ${fields.lastName}`} /><ReviewItem label="Age" value={`${age} years old`} /><ReviewItem label="Birth Date" value={fields.birthDate} />{aud === 'adult' ? <ReviewItem label="Registering" value="Themselves (adult)" /> : fOn('grade_as_sept') && <ReviewItem label="Grade" value={fields.gradeAsSept || "—"} />}</div>
                        </div>
                        <div style={{ border: "1px solid #eee", borderRadius: 8, overflow: "hidden" }}>
                            <div style={{ display: "flex", justifyContent: "space-between", alignItems: "center", padding: "12px 16px", background: "#FAFAFA", fontWeight: 700, fontSize: 14, borderBottom: "1px solid #eee" }}><span>Contact</span><button onClick={() => setStep(2)} style={editBtnStyle}>Edit</button></div>
                            <div className="sentry-review-grid"><ReviewItem label="Email" value={fields.email} />{aud === 'adult'
                                ? <ReviewItem label="Cell Phone" value={`${fields.selfPhone || ''}${fields.parent1Sms ? " (SMS ✓)" : ""}`} />
                                : <><ReviewItem label="Parent 1" value={`${fields.parent1Name} — ${fields.parent1Cell}${fields.parent1Sms ? " (SMS ✓)" : ""}`} />{fields.parent2Name && <ReviewItem label="Parent 2" value={`${fields.parent2Name} — ${fields.parent2Cell}${fields.parent2Sms ? " (SMS ✓)" : ""}`} />}</>}
                                {(fields.answers || {}).emergency_name && <ReviewItem label="Emergency Contact" value={`${fields.answers.emergency_name}${fields.answers.emergency_relationship ? ' (' + fields.answers.emergency_relationship + ')' : ''} — ${fields.answers.emergency_phone || ''}`} />}</div>
                        </div>
                        <div style={{ border: "1px solid #eee", borderRadius: 8, overflow: "hidden" }}>
                            <div style={{ display: "flex", justifyContent: "space-between", alignItems: "center", padding: "12px 16px", background: "#FAFAFA", fontWeight: 700, fontSize: 14, borderBottom: "1px solid #eee" }}><span>Classes ({selectedSessions.length})</span><button onClick={() => setStep(3)} style={editBtnStyle}>Edit</button></div>
                            {selectedSessions.map(sid => { const c = classes.find(cl => cl.sessionId === sid); if (!c) return null; return (
                                <div key={sid} style={{ display: "flex", justifyContent: "space-between", alignItems: "center", padding: "10px 16px", borderBottom: "1px solid #f0f0f0", fontSize: 14 }}><strong>{c.rawTitle}</strong><span style={{ color: "#666", fontSize: 13 }}>{c.day} · {c.time}</span></div>
                            ); })}
                        </div>
                    </div>
                    {ADDONS.reviewBoxes.map((Box, i) => <Box key={i} form={formKit} sessions={selectedSessions} classes={classes} />)}
                    <div style={{ background: "#F9F9F9", border: "1px solid #e0e0e0", borderRadius: 8, padding: 20, marginBottom: 20 }}>
                        <h4 style={{ fontSize: 15, fontWeight: 700, marginBottom: 10 }}>{WAIVER_TITLE}</h4>
                        <div style={{ fontSize: 12, lineHeight: 1.6, color: "#666", maxHeight: 140, overflowY: "auto", whiteSpace: "pre-line" }}>{WAIVER_TEXT}</div>
                    </div>
                    <DocsAgree agreed={agreedDocs} setAgreed={setAgreedDocs} />
                    <Field label="Type your full legal name as your signature" required>
                        <input style={{ ...inputStyle, fontStyle: "italic", fontSize: 18 }} value={fields.sigName || ''} onChange={(e) => setField('sigName', e.target.value)} placeholder="Full Legal Name" />
                    </Field>
                    <TurnstileBox onToken={setTsToken} resetKey={tsReset} />
                    <div className="sentry-step-nav">
                        <button style={btnBack} onClick={() => setStep(3)}>← Back</button>
                        <button style={{ ...btnPrimary(!!fields.sigName && docsReady(agreedDocs) && !submitting && (!tsOn() || !!tsToken) && addonsReady), fontSize: 16, padding: "16px 40px" }} disabled={!fields.sigName || !docsReady(agreedDocs) || submitting || (tsOn() && !tsToken) || !addonsReady} onClick={handleSubmit}>
                            {submitting ? "Submitting..." : "Submit Registration"}
                        </button>
                    </div>
                </div>
            )}
        </div>
    );
}


// ═════════════════════════════════════════════════════════════════════
//  CLOSED STATE
// ═════════════════════════════════════════════════════════════════════
function ClosedState() {
    return (
        <div className="sentry-form-wrap">
            <div className="sentry-step-card" style={{ textAlign: "center", padding: "48px 32px" }}>
                <div style={{ fontSize: 48, marginBottom: 16 }}>📅</div>
                <h2 style={{ fontSize: 24, fontWeight: 700, marginBottom: 12 }}>Registration is Currently Closed</h2>
                <p style={{ fontSize: 16, color: "#666", lineHeight: 1.6, maxWidth: 500, margin: "0 auto 24px" }}>
                    {ADDONS.closedLines.map((Line, i) => <Line key={i} />)}
                    {CONFIG.registration_opens && CONFIG.registration_open_date > TODAY ? <>Full registration opens on <strong>{CONFIG.registration_opens}</strong>.</> : <>Check back soon for next season's dates.</>}
                </p>
                <p style={{ fontSize: 14, color: "#666" }}>
                    Questions? Call <a href={"tel:" + STUDIO_PHONE.replace(/[^0-9]/g, '')} style={{ color: "var(--wp--preset--color--primary, #7C3AED)", fontWeight: 600 }}>{STUDIO_PHONE}</a> or email <a href={"mailto:" + STUDIO_EMAIL} style={{ color: "var(--wp--preset--color--primary, #7C3AED)", fontWeight: 600 }}>{STUDIO_EMAIL}</a>
                </p>
            </div>
        </div>
    );
}


// ═════════════════════════════════════════════════════════════════════
//  ROOT APP — Renders based on season mode from WP settings
// ═════════════════════════════════════════════════════════════════════
function App() {
    // 2.4.1: a mount point's own mode (data-mode) or the season's; add-ons (Studio Sentry Pro) supply other views.
    const mode = (mountEl && mountEl.dataset.mode) || SEASON_MODE;
    const View = ADDONS.views[mode];
    if (View) return <View />;
    if (mode === 'registration') return <FullRegistrationForm />;
    return <>{ADDONS.closedNotes.map((N, i) => <N key={i} />)}<ClosedState /></>;
}

// Mount once the page's scripts have run, so add-on scripts loaded after this one have registered.
const mountEl = document.getElementById('sentry-register-app');
let mounted = false;
function mount() {
    if (mounted || !mountEl) return;
    mounted = true;
    // React 18+ (WordPress 6.2+, the plugin's minimum) mounts with createRoot.
    ReactDOM.createRoot(mountEl).render(<App />);
}
if (document.readyState === 'complete') mount();
else { document.addEventListener('DOMContentLoaded', mount); window.addEventListener('load', mount); }
