const { useState, useEffect, useMemo } = React;
const API_BASE = (window.sentryConfig && window.sentryConfig.restUrl) || '/wp-json/sentry/v1/';
const NONCE = (window.sentryConfig && window.sentryConfig.nonce) || '';
// 1.22.1: a class with no upper age (stored as none, used as 99 for filtering) shows as "Ages 18+".
// 2.1.0: an empty upper age means none (99); 0 is a real limit, as the server checks it.
const maxAge = v => isNaN(parseInt(v)) ? 99 : parseInt(v);
const ageLabel = cls => cls.ageMax >= 99 ? `Ages ${cls.ageMin}+` : cls.ageMin === cls.ageMax ? `Age ${cls.ageMin}` : `Ages ${cls.ageMin}–${cls.ageMax}`;
const STUDIO_PHONE = (window.sentryConfig && window.sentryConfig.settings && window.sentryConfig.settings.studio_phone) || 'the studio';
const SEASON_MODE = (window.sentryConfig && window.sentryConfig.settings && window.sentryConfig.settings.season_mode) || 'closed';
const CFG = (window.sentryConfig && window.sentryConfig.settings) || {};
// 2.4.1: what a full class offers, as the site sends it (another plugin, such as Studio Sentry Pro's wait list,
// fills in full_action / full_note on the schedule rows), and that button's colours.
const FA_BTN = { background: CFG.full_action_bg || '#0F766E', color: CFG.full_action_color || '#FFFFFF', borderColor: CFG.full_action_bg || '#0F766E' };
const DAY_MAP = { 1: 'Monday', 2: 'Tuesday', 3: 'Wednesday', 4: 'Thursday', 5: 'Friday', 6: 'Saturday' };
const CAT_COLORS = {
    "Creative Movement": { bg: "#FDF0F7", border: "#C06098", text: "#8B2063" },
    "Pre-Ballet": { bg: "#F3EEF8", border: "#9B7AB8", text: "#6B4F8A" },
    "Hip Hop": { bg: "#EDF8F5", border: "#4DAF9E", text: "#2D7A6D" },
    "Jazz/Tap": { bg: "#FDF6EC", border: "#D49A3C", text: "#9A6E1E" },
    "Jazz": { bg: "#FDF1ED", border: "#CC7050", text: "#993D22" },
    "Tap": { bg: "#EEF5FA", border: "#5A9DBF", text: "#336B8A" },
    "Contemporary": { bg: "#F2F6EE", border: "#7A9A5E", text: "#4D6B36" },
    "Ballet": { bg: "#F6EEF6", border: "#B580B5", text: "#7A4D7A" },
    "Pointe": { bg: "#F0EDF6", border: "#8E7AB8", text: "#5E4A8A" },
};
// 2.2.0: Studio Sentry Pro's style library gives each style a colour (sentryConfig.settings.style_colors);
// otherwise the built-in colours above, then grey.
const STYLE_COLORS = (window.sentryConfig && window.sentryConfig.settings && window.sentryConfig.settings.style_colors) || {};
const mixHex = (hex, to, amt) => {
    const n = parseInt(String(hex).replace('#', ''), 16);
    if (isNaN(n)) return hex;
    const c = [n >> 16, (n >> 8) & 255, n & 255].map(v => Math.round(v + (to - v) * amt));
    return '#' + c.map(v => v.toString(16).padStart(2, '0')).join('');
};
function colorsOf(cat, fallback) {
    const hex = STYLE_COLORS[cat];
    if (hex) return { bg: mixHex(hex, 255, 0.9), border: hex, text: mixHex(hex, 0, 0.35) };
    return CAT_COLORS[cat] || fallback || { bg: '#f5f5f5', border: '#ccc', text: '#666' };
}
// 2.2.0: "What is Ballet?" with the style's definition, when Studio Sentry Pro's style library supplies one.
function StyleNote({ cls, color }) {
    if (!cls.styleDef) return null;
    return (
        <details className="sentry-style-note" style={{ margin: '6px 0 4px', fontSize: 13 }}>
            <summary style={{ cursor: 'pointer', fontWeight: 600, color: color || 'var(--wp--preset--color--primary, #7C3AED)' }}>What is {cls.styleName || cls.category}?</summary>
            <p style={{ margin: '6px 0 0', color: '#555', lineHeight: 1.5 }}>{cls.styleDef}</p>
            {cls.styleFacts && <p style={{ margin: '4px 0 0', color: '#777', fontSize: 12 }}>{cls.styleFacts}</p>}
        </details>
    );
}
function formatTime(t) {
    if (!t) return '';
    const [h, m] = t.split(':').map(Number);
    const ap = h >= 12 ? 'PM' : 'AM';
    const h12 = h === 0 ? 12 : h > 12 ? h - 12 : h;
    return `${h12}:${String(m).padStart(2, '0')} ${ap}`;
}
// "★ Audition" badge with an explanation that shows on hover, keyboard focus or tap (Oct 2026).
function AuditionBadge() {
    const [open, setOpen] = useState(false);
    return (
        <span style={{ position: 'relative', flexShrink: 0 }}
            onMouseEnter={() => setOpen(true)} onMouseLeave={() => setOpen(false)}>
            <button type="button" aria-label="Audition required: what does this mean?" aria-expanded={open}
                onClick={() => setOpen(o => !o)} onFocus={() => setOpen(true)} onBlur={() => setOpen(false)}
                style={{
                    background: '#FFF8E1', color: '#B45309', border: '1px solid #F7D9A0', padding: '2px 9px', borderRadius: 12,
                    fontSize: 12, fontWeight: 600, whiteSpace: 'nowrap', cursor: 'help', fontFamily: "'Lexend', sans-serif", lineHeight: 1.5,
                }}>★ Audition</button>
            {open && (
                <span role="tooltip" style={{
                    position: 'absolute', right: 0, top: 'calc(100% + 8px)', zIndex: 20, width: 220,
                    background: '#2b2228', color: '#fff', padding: '10px 12px', borderRadius: 8,
                    fontSize: 12, fontWeight: 400, lineHeight: 1.45, textAlign: 'left', boxShadow: '0 8px 20px rgba(0,0,0,0.2)',
                }}>
                    This class requires a teacher's recommendation or an audition before enrolling. Questions? Call {STUDIO_PHONE}.
                </span>
            )}
        </span>
    );
}

/* ── List layout (1.10.7, restyled 1.10.9 to match the site's newer pages) ──
   Same information as before: name, Audition badge, style, ages, full description, each session's day, time
   and spots, and the Register / full-class action / full / closed action. Styles are in public.css (.sentry-lc*). */
function SpotsBadge({ s }) {
    if (s.isFull) return <span className="sentry-lc-spots is-full">Full</span>;
    if (s.spotsLeft <= 3) return <span className="sentry-lc-spots is-low">{s.spotsLeft} left</span>;
    return <span className="sentry-lc-spots">{s.spotsLeft} spots</span>;
}
function ClassAction({ cls, showButton, buttonText, isRegOpen }) {
    const allFull = !cls.sessions.some(s => !s.isFull);
    if (showButton && !allFull) return <a className="sentry-lc-btn" href="/registration/" aria-label={`${buttonText} for ${cls.title}`}>{buttonText}</a>;
    if (isRegOpen && allFull && cls.fullAction) return (
        <>
            <a className="sentry-lc-btn is-wl" style={FA_BTN} href={cls.fullAction.url} aria-label={`${cls.fullAction.label}: ${cls.title}`}>{cls.fullAction.label}</a>
            {cls.fullAction.note && <span className="sentry-lc-note">{cls.fullAction.note}</span>}
        </>
    );
    if (isRegOpen && allFull && cls.fullNote) return <span className="sentry-lc-note">{cls.fullNote} Call <a href={'tel:' + STUDIO_PHONE.replace(/[^0-9+]/g, '')}>{STUDIO_PHONE}</a></span>;
    if (showButton && allFull) return <span className="sentry-lc-note">This class is full. Call <a href={'tel:' + STUDIO_PHONE.replace(/[^0-9+]/g, '')}>{STUDIO_PHONE}</a></span>;
    return <span className="sentry-lc-note"><em>Registration is currently closed</em></span>;
}
// "Ballet 1" -> "Ballet <strong>1</strong>", like the light and bold headings on the homepage and Recital page
function SplitTitle({ title }) {
    const t = String(title || '').trim();
    const i = t.lastIndexOf(' ');
    if (i < 1) return <strong>{t}</strong>;
    return <>{t.slice(0, i)} <strong>{t.slice(i + 1)}</strong></>;
}
function ClassList({ list, showSpots, showButton, buttonText, isRegOpen, groupOf }) {
    // 1.10.10: when sorted by type or availability, a heading starts each group
    let lastGroup = null;
    return (
        <div className="sentry-class-list">
            {list.map(cls => {
                const group = groupOf ? groupOf(cls) : null;
                const heading = group && group !== lastGroup ? group : null;
                lastGroup = group;
                const colors = colorsOf(cls.category);
                const ages = ageLabel(cls);
                const allFull = !cls.sessions.some(s => !s.isFull);
                const card = (
                    <article key={cls.classId} className={'sentry-lc' + (showSpots && allFull ? ' is-full' : '')}
                        style={{ '--sentry-lc-accent': colors.border, '--sentry-lc-tint': colors.bg, '--sentry-lc-text': colors.text }}>
                        <div className="sentry-lc-main">
                            <div className="sentry-lc-eyebrow">
                                <span className="sentry-lc-style">{cls.category}</span>
                                <span className="sentry-lc-dot" aria-hidden="true"></span>
                                <span>{ages}</span>
                                {cls.level && <><span className="sentry-lc-dot" aria-hidden="true"></span><span>{cls.level}</span></>}
                            </div>
                            <div className="sentry-lc-titlerow">
                                <h2 className="sentry-lc-title"><SplitTitle title={cls.title} /></h2>
                                {cls.audition && <AuditionBadge />}
                            </div>
                            {cls.instructor && <p className="sentry-lc-teacher">Taught by <strong>{cls.instructor}</strong></p>}
                            {cls.description && <p className="sentry-lc-desc">{cls.description}</p>}
                            <StyleNote cls={cls} color={colors.text} />
                        </div>
                        <aside className="sentry-lc-side" aria-label={`When ${cls.title} meets`}>
                            <div className="sentry-lc-side-h">When</div>
                            <ul className="sentry-lc-sessions">
                                {[...cls.sessions].sort((a, b) => a.dayNum - b.dayNum).map(s => (
                                    <li key={s.id}>
                                        <span className="sentry-lc-day">{s.day}</span>
                                        <span className="sentry-lc-time">{s.time}</span>
                                        {showSpots && <SpotsBadge s={s} />}
                                    </li>
                                ))}
                            </ul>
                            <div className="sentry-lc-action">
                                <ClassAction cls={cls} showButton={showButton} buttonText={buttonText} isRegOpen={isRegOpen} />
                            </div>
                        </aside>
                    </article>
                );
                if (!heading) return card;
                const gc = STYLE_COLORS[heading] || CAT_COLORS[heading] ? colorsOf(heading) : null;
                return (
                    <React.Fragment key={'g-' + cls.classId}>
                        <h3 className="sentry-lc-group" style={gc ? { '--sentry-lc-accent': gc.border } : undefined}>{heading}</h3>
                        {card}
                    </React.Fragment>
                );
            })}
        </div>
    );
}

// Availability (1.10.10): classes with openings first (most open spots first), then full classes that offer something
// (a wait list taking names, for example), then the other full classes.
function openSpots(c) { return c.sessions.reduce((n, s) => n + (s.isFull ? 0 : Math.max(0, s.spotsLeft)), 0); }
function availRank(c) {
    if (c.sessions.some(s => !s.isFull)) return 0;
    return c.fullAction ? 1 : 2;
}
function availLabel(c) {
    const r = availRank(c);
    return r === 0 ? 'Openings available' : r === 1 ? ('Full: ' + (c.fullAction.sort_label || c.fullAction.label)) : 'Full';
}
const SORT_LABELS = { name: 'Name (A to Z)', availability: 'Availability', age: 'Age group (youngest first)', style: (CFG.labels && CFG.labels.style) || 'Style' };   // 1.20.0: the studio type's word

function ClassesApp() {
    const [sessions, setSessions] = useState([]);
    const [loading, setLoading] = useState(true);
    const [filterCat, setFilterCat] = useState('All');
    const [filterAge, setFilterAge] = useState('');
    const [startCat, setStartCat] = useState('All');
    const [showAll, setShowAll] = useState(false);
    const [expandedDescs, setExpandedDescs] = useState({});
    const toggleDesc = (index) => {
        setExpandedDescs(prev => ({ ...prev, [index]: !prev[index] }));
    };
    const el = document.getElementById('sentry-classes-app');
    const config = el && el.dataset.config ? JSON.parse(el.dataset.config) : {};
    const columns = parseInt(config.columns) || 3;
    const initialLimit = parseInt(config.limit) || 0;
    const openOnly = config.open_only === '1' || config.open_only === 1 || config.open_only === true;
    // 1.10.7: layout="list" (one class under another, like the old Dance Classes page), sort, show_count
    const layout = config.layout === 'list' ? 'list' : 'cards';
    // 1.10.10: visitors can change the order with a "Sort by" menu (name, availability, age group, type).
    // sort="..." sets the starting order; "type" is the same as "style". show_sort="0" hides the menu (list), "1" shows it (cards).
    const SORTS = ['name', 'availability', 'age', 'style'];
    const wantSort = String(config.sort || '').toLowerCase() === 'type' ? 'style' : String(config.sort || '').toLowerCase();
    const startSort = SORTS.includes(wantSort) ? wantSort : (layout === 'list' ? 'name' : 'style');
    const [sortBy, setSortBy] = useState(startSort);
    const showSort = config.show_sort === undefined || config.show_sort === '' ? layout === 'list' : !(config.show_sort === '0' || config.show_sort === 0 || config.show_sort === false);
    // 1.10.11: filters="0" hides the style buttons, age box and sort menu (for short previews such as the homepage)
    const showFilters = !(config.filters === '0' || config.filters === 0 || config.filters === false);
    const showCount = !(config.show_count === '0' || config.show_count === 0 || config.show_count === false);

    // Registration state
    const isRegOpen = SEASON_MODE === 'registration';
    const isClosed = SEASON_MODE === 'closed';
    const showSpots = isRegOpen;
    // 2.4.1: the button the site asks for ("Register" while registration is open; another plugin can add one)
    const buttonText = CFG.register_button !== undefined ? String(CFG.register_button || '') : (isRegOpen ? 'Register' : '');
    const showButton = buttonText !== '';

    useEffect(() => {
        fetch(API_BASE + 'schedule', { headers: { 'X-WP-Nonce': NONCE } })
            .then(r => r.json())
            .then(data => {
                // Group sessions by class
                const classMap = {};
                data.forEach(s => {
                    const key = s.title + '|' + s.category;
                    if (!classMap[key]) {
                        classMap[key] = {
                            title: s.title,
                            description: s.description || '',
                            category: s.category || '',
                            ageMin: parseInt(s.age_min) || 0,
                            ageMax: maxAge(s.age_max),
                            audition: s.audition_required === '1' || s.audition_required === 1,
                            classId: parseInt(s.class_id),
                            instructor: s.instructor_name || '',   // 1.18.0 (only while Instructors is on)
                            fullAction: s.full_action && s.full_action.url ? s.full_action : null,   // 2.4.1
                            fullNote: s.full_note || '',
                            level: s.level || '',                    // 2.2.0 (Studio Sentry Pro style library)
                            styleName: s.style_name || '',
                            styleDef: s.style_definition || '',
                            styleFacts: s.style_facts || '',
                            sessions: [],
                        };
                    }
                    classMap[key].sessions.push({
                        id: s.id,
                        day: DAY_MAP[s.day_of_week] || '',
                        dayNum: parseInt(s.day_of_week),
                        time: formatTime(s.start_time) + '–' + formatTime(s.end_time),
                        spotsLeft: parseInt(s.max_capacity) - parseInt(s.current_enrolled),
                        isFull: parseInt(s.current_enrolled) >= parseInt(s.max_capacity),
                        location: s.location || '',
                    });
                });
                let list = Object.values(classMap);
                // open_only (1.9.1): homepage "openings left" list hides classes where every session is full
                if (openOnly && SEASON_MODE === 'registration') list = list.filter(c => c.sessions.some(s => !s.isFull));
                // 1.10.8: category="Ballet" and age="7" set the starting filters (visitors can still change them)
                const want = String(config.category || '').trim().toLowerCase();
                const match = want ? list.map(c => c.category).find(c => c && c.toLowerCase() === want) : '';
                if (match) { setFilterCat(match); setStartCat(match); }
                if (config.age && !isNaN(parseInt(config.age))) setFilterAge(String(parseInt(config.age)));
                setSessions(list);
                setLoading(false);
            })
            .catch(() => setLoading(false));
    }, []);

    const categories = useMemo(() => [...new Set(sessions.map(c => c.category).filter(Boolean))].sort(), [sessions]);

    const filtered = useMemo(() => {
        let list = sessions;
        if (filterCat !== 'All') list = list.filter(c => c.category === filterCat);
        if (filterAge) {
            const age = parseInt(filterAge);
            if (!isNaN(age)) list = list.filter(c => age >= c.ageMin && age <= c.ageMax);
        }
        const byName = (a, b) => a.title.localeCompare(b.title, undefined, { numeric: true, sensitivity: 'base' });
        list = [...list].sort(
            sortBy === 'name' ? byName
            : sortBy === 'age' ? (a, b) => a.ageMin - b.ageMin || a.ageMax - b.ageMax || byName(a, b)
            : sortBy === 'availability' ? (a, b) => availRank(a) - availRank(b) || openSpots(b) - openSpots(a) || byName(a, b)
            : (a, b) => a.category.localeCompare(b.category) || byName(a, b)
        );
        return list;
    }, [sessions, filterCat, filterAge, sortBy]);

    // Apply limit: only on initial load when no filters are active
    const startAge = config.age && !isNaN(parseInt(config.age)) ? String(parseInt(config.age)) : '';
    const isFiltered = filterCat !== startCat || filterAge !== startAge;   // the starting filters still allow the limit
    const hasLimit = initialLimit > 0 && !showAll && !isFiltered;
    const display = hasLimit ? filtered.slice(0, initialLimit) : filtered;
    const hiddenCount = hasLimit ? filtered.length - initialLimit : 0;

    if (loading) {
        return <div className="sentry-app-loading" style={{ textAlign: 'center', padding: 40, color: '#666', fontFamily: "'Lexend', sans-serif" }}>Loading classes...</div>;
    }

    return (
        <div style={{ fontFamily: "'Lexend', sans-serif", maxWidth: "none", margin: '0 auto' }}>
            {/* Filters (1.10.9: in a panel in the list layout) */}
            {showFilters && <div className={layout === 'list' ? 'sentry-lc-filters' : undefined}>
            {layout === 'list' && <div className="sentry-lc-filters-h"><span className="sentry-lc-filters-eyebrow">Find a class</span>{showCount && <span className="sentry-lc-count" aria-live="polite">Showing {display.length}{hasLimit ? ` of ${filtered.length}` : ''} class{filtered.length !== 1 ? 'es' : ''}{filterAge ? ` for age ${filterAge}` : ''}{filterCat !== 'All' ? ` in ${filterCat}` : ''}</span>}</div>}
            <div style={{ display: 'flex', gap: 12, marginBottom: layout === 'list' ? 0 : 24, flexWrap: 'wrap', alignItems: 'center' }}>
                <div style={{ display: 'flex', gap: 6, flexWrap: 'wrap' }}>
                    <button onClick={() => { setFilterCat('All'); setShowAll(false); }} style={{
                        padding: '8px 16px', borderRadius: 20, border: filterCat === 'All' ? '2px solid var(--wp--preset--color--primary, #7C3AED)' : '2px solid #ddd',
                        background: filterCat === 'All' ? '#FFF0F6' : '#fff', color: filterCat === 'All' ? 'var(--wp--preset--color--primary, #7C3AED)' : '#666',
                        fontSize: 13, fontWeight: 600, cursor: 'pointer', fontFamily: "'Lexend', sans-serif"
                    }}>{showCount ? `All (${sessions.length})` : 'All'}</button>
                    {categories.map(cat => {
                        const count = sessions.filter(c => c.category === cat).length;
                        const colors = colorsOf(cat);
                        const active = filterCat === cat;
                        return (
                            <button key={cat} onClick={() => setFilterCat(cat)} style={{
                                padding: '8px 16px', borderRadius: 20, border: `2px solid ${active ? colors.border : '#ddd'}`,
                                background: active ? colors.bg : '#fff', color: active ? colors.text : '#666',
                                fontSize: 13, fontWeight: 600, cursor: 'pointer', fontFamily: "'Lexend', sans-serif"
                            }}>{showCount ? `${cat} (${count})` : cat}</button>
                        );
                    })}
                </div>
                <div className="sentry-ctls" style={{ marginLeft: 'auto', display: 'flex', alignItems: 'center', gap: '8px 18px', flexWrap: 'wrap' }}>
                    <span className="sentry-ctl" style={{ display: 'flex', alignItems: 'center', gap: 6, whiteSpace: 'nowrap' }}>
                    <label htmlFor="sentry-student-age" style={{ fontSize: 13, fontWeight: 600, color: '#666' }}>Student's Age:</label>
                    <input id="sentry-student-age" type="number" min="2" max="18" placeholder="—" value={filterAge} onChange={(e) => setFilterAge(e.target.value)}
                        style={{ width: 60, padding: '6px 10px', border: '1px solid #ddd', borderRadius: 6, fontSize: 14, fontFamily: "'Lexend', sans-serif" }} />
                    {filterAge && <button onClick={() => setFilterAge('')} style={{ background: 'none', border: 'none', color: 'var(--wp--preset--color--primary, #7C3AED)', cursor: 'pointer', fontSize: 12, fontWeight: 600 }}>Clear</button>}
                    </span>
                    {showSort && <span className="sentry-ctl sentry-ctl-sort" style={{ display: 'flex', alignItems: 'center', gap: 6, whiteSpace: 'nowrap' }}>
                        <label htmlFor="sentry-class-sort" className="sentry-sort-label">Sort by:</label>
                        <select id="sentry-class-sort" className="sentry-sort-select" value={sortBy} onChange={(e) => setSortBy(e.target.value)}>
                            {SORTS.filter(k => k !== 'availability' || showSpots).map(k => <option key={k} value={k}>{SORT_LABELS[k]}</option>)}
                        </select>
                    </span>}
                </div>
            </div>

            </div>}

            {/* Results count (optional, show_count="0" hides it and the numbers on the buttons; in the list layout it sits in the filter panel) */}
            {showCount && (layout !== 'list' || !showFilters) && <div className="sentry-classes-count" style={{ fontSize: 13, color: '#666', marginBottom: 16 }}>
                {!showFilters && hasLimit
                    ? `${display.length} of ${filtered.length} class${filtered.length !== 1 ? 'es' : ''}${openOnly && isRegOpen ? ' with openings' : ''}`
                    : <>Showing {display.length}{hasLimit ? ` of ${filtered.length}` : ''} class{filtered.length !== 1 ? 'es' : ''}</>}
                {filterAge ? ` for age ${filterAge}` : ''}
                {filterCat !== 'All' ? ` in ${filterCat}` : ''}
            </div>}

            {/* Class Cards Grid */}
            {display.length === 0 ? (
                <div style={{ textAlign: 'center', padding: 40, color: '#6b6b6b' }}>
                    No classes found{filterAge ? ` for age ${filterAge}` : ''}{filterCat !== 'All' ? ` in ${filterCat}` : ''}. Try a different filter.
                </div>
            ) : layout === 'list' ? (
                <ClassList list={display} showSpots={showSpots} showButton={showButton} buttonText={buttonText} isRegOpen={isRegOpen}
                    groupOf={sortBy === 'style' ? (c => c.category) : sortBy === 'availability' && showSpots ? availLabel : null} />
            ) : (
                <div style={{ display: 'grid', gridTemplateColumns: `repeat(${columns}, 1fr)`, gap: 16 }} className="sentry-classes-grid">
                    {display.map((cls, i) => {
                        i = cls.classId;   // 1.10.7: remember "Class Details" per class, not per position in the list
                        const colors = colorsOf(cls.category, { bg: '#f9f9f9', border: '#ccc', text: '#666' });
                        const anyOpen = cls.sessions.some(s => !s.isFull);
                        const allFull = !anyOpen;
                        return (
                            <div key={i} style={{
                                background: '#fff', borderRadius: 12, border: '1px solid #eee',
                                borderTop: `4px solid ${colors.border}`, overflow: 'visible', position: 'relative',
                                boxShadow: '0 1px 4px rgba(0,0,0,0.06)', display: 'flex', flexDirection: 'column',
                            }}>
                                <div style={{ padding: '20px 20px 12px' }}>
                                    <div style={{ display: 'flex', justifyContent: 'space-between', alignItems: 'flex-start', gap: 8, marginBottom: 8 }}>
                                        <h3 style={{ fontSize: 16, fontWeight: 700, color: '#1A1A1A', margin: 0 }}>
                                            {cls.title}
                                        </h3>
                                        {/* Audition sits on the title line (Oct 2026) so cards stay the same height */}
                                        {cls.audition && <AuditionBadge />}
                                    </div>
                                    <div style={{ display: 'flex', gap: 6, flexWrap: 'wrap', marginBottom: 10 }}>
                                        <span style={{ background: colors.bg, color: colors.text, padding: '2px 10px', borderRadius: 12, fontSize: 12, fontWeight: 600 }}>{cls.category}</span>
                                        <span style={{ background: '#f5f5f5', color: '#666', padding: '2px 10px', borderRadius: 12, fontSize: 12, fontWeight: 600 }}>
                                            {ageLabel(cls)}
                                        </span>
                                        {cls.level && <span style={{ background: '#f5f5f5', color: '#666', padding: '2px 10px', borderRadius: 12, fontSize: 12, fontWeight: 600 }}>{cls.level}</span>}
                                    </div>
                                    <StyleNote cls={cls} color={colors.text} />
                                    {cls.instructor && <div style={{ fontSize: 12, color: '#555', margin: '-4px 0 8px' }}>Taught by <strong style={{ color: '#333' }}>{cls.instructor}</strong></div>}
                                    {cls.description && (
                                        <div style={{ marginBottom: 4 }}>
                                            <button onClick={() => toggleDesc(i)} style={{
                                                display: 'flex', alignItems: 'center', gap: 6, background: 'none', border: 'none',
                                                cursor: 'pointer', padding: '4px 0', fontSize: 12, fontWeight: 600, color: 'var(--wp--preset--color--primary, #7C3AED)',
                                                fontFamily: "'Lexend', sans-serif",
                                            }}>
                                                <span style={{
                                                    display: 'inline-block', width: 16, height: 16, borderRadius: '50%',
                                                    border: '1.5px solid var(--wp--preset--color--primary, #7C3AED)', textAlign: 'center', lineHeight: '13px',
                                                    fontSize: 12, fontWeight: 700, transition: 'transform 0.2s ease',
                                                    transform: expandedDescs[i] ? 'rotate(45deg)' : 'none',
                                                }}>+</span>
                                                {expandedDescs[i] ? 'Hide Details' : 'Class Details'}
                                            </button>
                                            {expandedDescs[i] && (
                                                <p style={{ fontSize: 13, color: '#666', lineHeight: 1.5, margin: '8px 0 4px',
                                                    padding: '10px 12px', background: '#fafafa', borderRadius: 6, borderLeft: `3px solid ${colors.border}` }}>
                                                    {cls.description}
                                                </p>
                                            )}
                                        </div>
                                    )}
                                </div>

                                {/* Sessions list */}
                                <div style={{ borderTop: '1px solid #f0f0f0', padding: '0', flex: 1 }}>
                                    {cls.sessions.sort((a, b) => a.dayNum - b.dayNum).map((s, j) => (
                                        <div key={j} style={{ padding: '8px 20px', borderBottom: j < cls.sessions.length - 1 ? '1px solid #f8f8f8' : 'none' }}>
                                            {/* Line 1: day and spots; line 2: time. Nothing wraps (Oct 2026). */}
                                            <div style={{ display: 'flex', justifyContent: 'space-between', alignItems: 'center', gap: 8 }}>
                                                <span style={{ fontSize: 13, fontWeight: 600, color: '#444', whiteSpace: 'nowrap' }}>{s.day}</span>
                                                {/* Spots — only shown during registration */}
                                                {showSpots && (
                                                    s.isFull ? (
                                                        <span style={{ background: '#FFEBEE', color: '#C62828', padding: '2px 8px', borderRadius: 10, fontSize: 12, fontWeight: 700, whiteSpace: 'nowrap' }}>FULL</span>
                                                    ) : s.spotsLeft <= 3 ? (
                                                        <span style={{ background: '#FFF3E0', color: '#B23C00', padding: '2px 8px', borderRadius: 10, fontSize: 12, fontWeight: 700, whiteSpace: 'nowrap' }}>{s.spotsLeft} left</span>
                                                    ) : (
                                                        <span style={{ background: '#E8F5E9', color: '#2E7D32', padding: '2px 8px', borderRadius: 10, fontSize: 12, fontWeight: 700, whiteSpace: 'nowrap' }}>{s.spotsLeft} spots</span>
                                                    )
                                                )}
                                            </div>
                                            <div style={{ fontSize: 12, color: '#666', marginTop: 2, whiteSpace: 'nowrap' }}>{s.time}</div>
                                        </div>
                                    ))}
                                </div>

                                {/* CTA — controlled by season mode */}
                                <div style={{ padding: '12px 20px', borderTop: '1px solid #f0f0f0' }}>
                                    {showButton && !allFull ? (
                                        <a href={CFG.registration_url || '/registration/'} style={{
                                            display: 'block', textAlign: 'center', padding: '10px', background: 'var(--wp--preset--color--primary, #7C3AED)', color: '#fff',
                                            borderRadius: 6, textDecoration: 'none', fontSize: 13, fontWeight: 700, letterSpacing: 0.3,
                                        }}>{buttonText}</a>
                                    ) : isRegOpen && allFull && cls.fullAction ? (
                                        <div style={{ textAlign: 'center' }}>
                                            <a href={cls.fullAction.url} style={{
                                                display: 'block', textAlign: 'center', padding: '9px', background: FA_BTN.background, color: FA_BTN.color,
                                                border: `1.5px solid ${FA_BTN.borderColor}`, borderRadius: 6, textDecoration: 'none', fontSize: 13, fontWeight: 700, letterSpacing: 0.3,
                                            }}>{cls.fullAction.label}</a>
                                            {cls.fullAction.note && <div style={{ fontSize: 12, color: '#666', marginTop: 6 }}>{cls.fullAction.note}</div>}
                                        </div>
                                    ) : isRegOpen && allFull && cls.fullNote ? (
                                        <div style={{ textAlign: 'center', fontSize: 12, color: '#6b6b6b' }}>
                                            {cls.fullNote} Call {STUDIO_PHONE}
                                        </div>
                                    ) : showButton && allFull ? (
                                        <div style={{ textAlign: 'center', fontSize: 12, color: '#6b6b6b' }}>
                                            Class full — call {STUDIO_PHONE}
                                        </div>
                                    ) : (
                                        <div style={{ textAlign: 'center', fontSize: 12, color: '#6b6b6b', fontStyle: 'italic' }}>
                                            Registration is currently closed
                                        </div>
                                    )}
                                </div>
                            </div>
                        );
                    })}
                </div>
            )}

            {/* View All Classes button — only shows when limit is active */}
            {hasLimit && hiddenCount > 0 && (
                <div style={{ textAlign: 'center', marginTop: 32 }}>
                    {(() => { const moreStyle = {
                        padding: '10px 40px',
                        fontSize: '0.8rem',
                        fontWeight: 500,
                        letterSpacing: '0.08em',
                        textTransform: 'uppercase',
                        color: 'var(--wp--preset--color--primary, #7C3AED)',
                        background: 'transparent',
                        border: '1.5px solid var(--wp--preset--color--primary, #7C3AED)',
                        borderRadius: 5,
                        lineHeight: '1.3rem',
                        cursor: 'pointer',
                        fontFamily: "'Lexend', sans-serif",
                        transition: 'all 0.25s ease',
                    };
                    const over = (e) => { e.currentTarget.style.background = 'var(--wp--preset--color--primary, #7C3AED)'; e.currentTarget.style.color = '#fff'; };
                    const out = (e) => { e.currentTarget.style.background = 'transparent'; e.currentTarget.style.color = 'var(--wp--preset--color--primary, #7C3AED)'; };
                    // 1.13.2: with more_url (the homepage preview), the button opens the classes page
                    return config.more_url
                        ? <a href={config.more_url} style={{ ...moreStyle, display: 'inline-block', textDecoration: 'none' }} onMouseEnter={over} onMouseLeave={out}>View All Classes</a>
                        : <button onClick={() => setShowAll(true)} style={moreStyle} onMouseEnter={over} onMouseLeave={out}>View All Classes ({filtered.length})</button>;
                    })()}
                </div>
            )}

        </div>
    );
}

const mountEl = document.getElementById('sentry-classes-app');
if (mountEl) {
    // React 18+ (WordPress 6.2+, the plugin's minimum) mounts with createRoot.
    ReactDOM.createRoot(mountEl).render(<ClassesApp />);
}
