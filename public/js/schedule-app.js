const { useState, useEffect, useMemo, useCallback } = React;

const API_BASE = (window.sentryConfig && window.sentryConfig.restUrl) || '/wp-json/sentry/v1/';
const NONCE = (window.sentryConfig && window.sentryConfig.nonce) || '';
const STUDIO_PHONE = (window.sentryConfig && window.sentryConfig.settings && window.sentryConfig.settings.studio_phone) || 'the studio';

const DAYS = ['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday'];
const DAYS_FULL = ['Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday'];
const DAY_MAP = { 0: 'Sunday', 1: 'Monday', 2: 'Tuesday', 3: 'Wednesday', 4: 'Thursday', 5: 'Friday', 6: 'Saturday' };
const MONTH_NAMES = ['January', 'February', 'March', 'April', 'May', 'June', 'July', 'August', 'September', 'October', 'November', 'December'];
const CAL_DAYS = ['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'];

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
// 2.2.0: colours from Studio Sentry Pro's style library when it is on (sentryConfig.settings.style_colors).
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
    return CAT_COLORS[cat] || fallback;
}

function formatTime(t) {
    if (!t) return '';
    const [h, m] = t.split(':').map(Number);
    const ap = h >= 12 ? 'PM' : 'AM';
    const h12 = h === 0 ? 12 : h > 12 ? h - 12 : h;
    return `${h12}:${String(m).padStart(2, '0')} ${ap}`;
}

function formatTimeShort(t) {
    if (!t) return '';
    const [h, m] = t.split(':').map(Number);
    const ap = h >= 12 ? 'p' : 'a';
    const h12 = h === 0 ? 12 : h > 12 ? h - 12 : h;
    return m === 0 ? `${h12}${ap}` : `${h12}:${String(m).padStart(2, '0')}${ap}`;
}

function useIsMobile(breakpoint = 768) {
    const [isMobile, setIsMobile] = useState(window.innerWidth < breakpoint);
    useEffect(() => {
        const handler = () => setIsMobile(window.innerWidth < breakpoint);
        window.addEventListener('resize', handler);
        return () => window.removeEventListener('resize', handler);
    }, [breakpoint]);
    return isMobile;
}

function CategoryFilter({ categories, sessions, filterCat, setFilterCat, isMobile }) {
    if (isMobile) {
        return (
            <div style={{ marginBottom: 16 }}>
                <select aria-label="Style" value={filterCat} onChange={(e) => setFilterCat(e.target.value)} style={{
                    width: '100%', padding: '10px 14px', fontSize: 14, fontWeight: 500,
                    fontFamily: "'Lexend', sans-serif", border: '1.5px solid #ddd',
                    borderRadius: 6, background: '#fff', color: '#333', appearance: 'auto',
                }}>
                    <option value="All">All Styles ({sessions.length})</option>
                    {categories.map(cat => {
                        const count = sessions.filter(s => s.category === cat).length;
                        return <option key={cat} value={cat}>{cat} ({count})</option>;
                    })}
                </select>
            </div>
        );
    }
    return (
        <div style={{ display: 'flex', gap: 8, marginBottom: 20, flexWrap: 'wrap' }}>
            <button onClick={() => setFilterCat('All')} style={{
                padding: '6px 14px', borderRadius: 20, border: filterCat === 'All' ? '2px solid var(--wp--preset--color--primary, #7C3AED)' : '2px solid #ddd',
                background: filterCat === 'All' ? '#FFF0F6' : '#fff', color: filterCat === 'All' ? 'var(--wp--preset--color--primary, #7C3AED)' : '#666',
                fontSize: 12, fontWeight: 600, cursor: 'pointer', fontFamily: "'Lexend', sans-serif"
            }}>All Styles</button>
            {categories.map(cat => {
                const colors = colorsOf(cat, { bg: '#f5f5f5', border: '#ccc', text: '#666' });
                const active = filterCat === cat;
                return (
                    <button key={cat} onClick={() => setFilterCat(cat)} style={{
                        padding: '6px 14px', borderRadius: 20, border: `2px solid ${active ? colors.border : '#ddd'}`,
                        background: active ? colors.bg : '#fff', color: active ? colors.text : '#666',
                        fontSize: 12, fontWeight: 600, cursor: 'pointer', fontFamily: "'Lexend', sans-serif"
                    }}>{cat}</button>
                );
            })}
        </div>
    );
}

function SpotsBadge({ s }) {
    return s.isFull ? (
        <span style={{ background: '#FFEBEE', color: '#C62828', padding: '3px 10px', borderRadius: 12, fontSize: 12, fontWeight: 700, whiteSpace: 'nowrap' }}>FULL</span>
    ) : s.spotsLeft <= 3 ? (
        <span style={{ background: '#FFF3E0', color: '#B23C00', padding: '3px 10px', borderRadius: 12, fontSize: 12, fontWeight: 700, whiteSpace: 'nowrap' }}>{s.spotsLeft} left</span>
    ) : (
        <span style={{ background: '#E8F5E9', color: '#2E7D32', padding: '3px 10px', borderRadius: 12, fontSize: 12, fontWeight: 700, whiteSpace: 'nowrap' }}>{s.spotsLeft} spots</span>
    );
}

function SessionCard({ s, compact }) {
    const colors = colorsOf(s.category, { bg: '#f9f9f9', border: '#ccc', text: '#666' });
    const audition = s.audition_required === '1' || s.audition_required === 1;
    // 1.22.1: on phones the card reads top to bottom: time and spots, the class, its tags, then teacher and room.
    if (compact) {
        return (
            <div style={{
                padding: '14px 16px', background: '#fff', borderRadius: 10, border: '1px solid #eee',
                borderLeft: `4px solid ${colors.border}`, boxShadow: '0 1px 3px rgba(0,0,0,0.05)',
            }}>
                <div style={{ display: 'flex', justifyContent: 'space-between', alignItems: 'center', gap: 10 }}>
                    <div style={{ fontSize: 14, fontWeight: 700, color: '#1A1A1A' }}>{s.timeDisplay}</div>
                    <SpotsBadge s={s} />
                </div>
                <div style={{ fontSize: 16, fontWeight: 600, color: '#1A1A1A', marginTop: 6 }}>{s.title}{audition ? '*' : ''}</div>
                <div style={{ display: 'flex', gap: 8, marginTop: 6, flexWrap: 'wrap', alignItems: 'center' }}>
                    <span style={{ background: colors.bg, color: colors.text, padding: '2px 9px', borderRadius: 10, fontSize: 12, fontWeight: 600 }}>{s.category}</span>
                    <span style={{ fontSize: 13, color: '#555' }}>{s.ageRange}</span>
                    {audition && <span style={{ fontSize: 13, color: '#A15C00' }}>★ Audition</span>}
                </div>
                {(s.instructor_name || s.location) && (
                    <div style={{ fontSize: 13, color: '#555', marginTop: 6 }}>
                        {s.instructor_name ? `Taught by ${s.instructor_name}` : ''}{s.instructor_name && s.location ? ' · ' : ''}{s.location || ''}
                    </div>
                )}
            </div>
        );
    }
    return (
        <div style={{
            display: 'flex', alignItems: 'center', gap: compact ? 12 : 16, padding: compact ? '12px 16px' : '16px 20px',
            background: '#fff', borderRadius: 10, border: '1px solid #eee',
            borderLeft: `4px solid ${colors.border}`, boxShadow: '0 1px 3px rgba(0,0,0,0.05)', flexWrap: 'wrap',
        }}>
            <div style={{ minWidth: compact ? 80 : 100 }}>
                <div style={{ fontSize: compact ? 14 : 15, fontWeight: 700, color: '#1A1A1A' }}>{s.timeDisplay}</div>
            </div>
            <div style={{ flex: 1, minWidth: 140 }}>
                <div style={{ fontSize: compact ? 14 : 16, fontWeight: 600, color: '#1A1A1A' }}>
                    {s.title}{s.audition_required === '1' || s.audition_required === 1 ? '*' : ''}
                </div>
                <div style={{ display: 'flex', gap: 6, marginTop: 3, flexWrap: 'wrap', alignItems: 'center' }}>
                    <span style={{ background: colors.bg, color: colors.text, padding: '1px 8px', borderRadius: 10, fontSize: 12, fontWeight: 600 }}>{s.category}</span>
                    <span style={{ fontSize: 12, color: '#666' }}>{s.ageRange}</span>
                    {(s.audition_required === '1' || s.audition_required === 1) && (
                        <span style={{ fontSize: 12, color: '#A15C00' }}>★ Audition</span>
                    )}
                </div>
                {s.instructor_name && <div style={{ fontSize: 12, color: '#555', marginTop: 3 }}>Taught by {s.instructor_name}</div>}
            </div>
            <div style={{ textAlign: 'right', minWidth: compact ? 60 : 100 }}>
                {s.isFull ? (
                    <span style={{ background: '#FFEBEE', color: '#C62828', padding: '3px 10px', borderRadius: 12, fontSize: 12, fontWeight: 700 }}>FULL</span>
                ) : s.spotsLeft <= 3 ? (
                    <span style={{ background: '#FFF3E0', color: '#B23C00', padding: '3px 10px', borderRadius: 12, fontSize: 12, fontWeight: 700 }}>{s.spotsLeft} left</span>
                ) : (
                    <span style={{ background: '#E8F5E9', color: '#2E7D32', padding: '3px 10px', borderRadius: 12, fontSize: 12, fontWeight: 700 }}>{s.spotsLeft} spots</span>
                )}
                {s.location && <div style={{ fontSize: 12, color: '#6b6b6b', marginTop: 4 }}>{s.location}</div>}
            </div>
        </div>
    );
}

// Same start time: lower "Order" first (Studio Sentry > Classes > session), then class name with numbers in order (Pointe 1 before Pointe 2).
function bySchedule(a, b) {
    return (a.start_time || "").localeCompare(b.start_time || "")
        || ((parseInt(a.sort_order, 10) || 0) - (parseInt(b.sort_order, 10) || 0))
        || (a.title || "").localeCompare(b.title || "", undefined, { numeric: true });
}

function WeekView({ sessions, startCat }) {
    const [activeDay, setActiveDay] = useState(null);
    const [filterCat, setFilterCat] = useState(startCat || 'All');
    const isMobile = useIsMobile();

    useEffect(() => {
        const today = new Date().getDay();
        const todayName = DAY_MAP[today];
        setActiveDay(todayName && DAYS.includes(todayName) ? todayName : 'Monday');
    }, []);

    const categories = useMemo(() => [...new Set(sessions.map(s => s.category).filter(Boolean))].sort(), [sessions]);
    const filtered = useMemo(() => {
        let list = sessions.filter(s => s.dayName === activeDay);
        if (filterCat !== 'All') list = list.filter(s => s.category === filterCat);
        list.sort(bySchedule);
        return list;
    }, [sessions, activeDay, filterCat]);

    return (
        <div>
            <div style={{ display: 'flex', gap: 0, borderBottom: '2px solid #e0e0e0', marginBottom: 20, overflowX: 'auto' }}>
                {DAYS.map(day => {
                    const count = sessions.filter(s => s.dayName === day).length;
                    const active = activeDay === day;
                    return (
                        <button key={day} onClick={() => setActiveDay(day)} aria-pressed={active} style={{
                            padding: isMobile ? '8px 2px' : '12px 20px', border: 'none',
                            borderBottom: active ? '3px solid var(--wp--preset--color--primary, #7C3AED)' : '3px solid transparent',
                            background: 'none', cursor: 'pointer', fontFamily: "'Lexend', sans-serif",
                            fontSize: isMobile ? 14 : 14, fontWeight: active ? 700 : 500,
                            color: active ? 'var(--wp--preset--color--primary, #7C3AED)' : '#555', whiteSpace: 'nowrap', transition: 'all 0.15s',
                            flex: isMobile ? '1 1 0' : 'none', minWidth: 0, textAlign: 'center',
                            display: isMobile ? 'flex' : 'block', flexDirection: 'column', alignItems: 'center', minHeight: isMobile ? 48 : 'auto',
                        }}>
                            {isMobile ? day.slice(0, 3) : day}
                            {/* 1.22.1: on phones the count sits under the day, so every day fits without scrolling sideways */}
                            <span style={{ fontSize: 12, color: active ? 'var(--wp--preset--color--primary, #7C3AED)' : '#6B7280', marginLeft: isMobile ? 0 : 3 }}>{isMobile ? count : `(${count})`}</span>
                        </button>
                    );
                })}
            </div>
            <CategoryFilter categories={categories} sessions={sessions} filterCat={filterCat} setFilterCat={setFilterCat} isMobile={isMobile} />
            {filtered.length === 0 ? (
                <div style={{ textAlign: 'center', padding: 40, color: '#6b6b6b' }}>No classes on {activeDay}{filterCat !== 'All' ? ` for ${filterCat}` : ''}.</div>
            ) : (
                <div style={{ display: 'flex', flexDirection: 'column', gap: 10 }}>
                    {filtered.map((s, i) => <SessionCard key={i} s={s} compact={isMobile} />)}
                </div>
            )}
        </div>
    );
}

function MonthView({ sessions, startCat }) {
    const now = new Date();
    const isMobile = useIsMobile();
    const [currentMonth, setCurrentMonth] = useState(now.getMonth());
    const [currentYear, setCurrentYear] = useState(now.getFullYear());
    const [selectedDate, setSelectedDate] = useState(null);
    const [mobileDate, setMobileDate] = useState(new Date(now.getFullYear(), now.getMonth(), now.getDate()));
    const [filterCat, setFilterCat] = useState(startCat || 'All');

    const categories = useMemo(() => [...new Set(sessions.map(s => s.category).filter(Boolean))].sort(), [sessions]);

    const sessionsByDow = useMemo(() => {
        const map = {};
        sessions.forEach(s => {
            const dow = parseInt(s.day_of_week);
            if (!map[dow]) map[dow] = [];
            map[dow].push(s);
        });
        Object.keys(map).forEach(k => map[k].sort(bySchedule));
        return map;
    }, [sessions]);

    const getSessionsForDate = useCallback((date) => {
        const dow = date.getDay();
        let list = sessionsByDow[dow] || [];
        list = list.filter(s => {
            if (s.start_date && s.end_date) {
                const sDate = new Date(s.start_date);
                const eDate = new Date(s.end_date);
                return date >= sDate && date <= eDate;
            }
            return true;
        });
        if (filterCat !== 'All') list = list.filter(s => s.category === filterCat);
        return list;
    }, [sessionsByDow, filterCat]);

    const getSessionsForDay = useCallback((day) => {
        if (!day) return [];
        return getSessionsForDate(new Date(currentYear, currentMonth, day));
    }, [getSessionsForDate, currentMonth, currentYear]);

    const prevMonth = () => { if (currentMonth === 0) { setCurrentMonth(11); setCurrentYear(y => y - 1); } else setCurrentMonth(m => m - 1); setSelectedDate(null); };
    const nextMonth = () => { if (currentMonth === 11) { setCurrentMonth(0); setCurrentYear(y => y + 1); } else setCurrentMonth(m => m + 1); setSelectedDate(null); };
    const goToToday = () => { setCurrentMonth(now.getMonth()); setCurrentYear(now.getFullYear()); setSelectedDate(now.getDate()); };
    const isToday = (day) => day && currentMonth === now.getMonth() && currentYear === now.getFullYear() && day === now.getDate();

    const prevDay = () => setMobileDate(d => { const n = new Date(d); n.setDate(n.getDate() - 1); return n; });
    const nextDay = () => setMobileDate(d => { const n = new Date(d); n.setDate(n.getDate() + 1); return n; });
    const goToTodayMobile = () => setMobileDate(new Date(now.getFullYear(), now.getMonth(), now.getDate()));
    const isMobileToday = mobileDate.getFullYear() === now.getFullYear() && mobileDate.getMonth() === now.getMonth() && mobileDate.getDate() === now.getDate();
    const mobileSessions = useMemo(() => getSessionsForDate(mobileDate), [getSessionsForDate, mobileDate]);

    const calendarDays = useMemo(() => {
        const firstDay = new Date(currentYear, currentMonth, 1);
        const daysInMonth = new Date(currentYear, currentMonth + 1, 0).getDate();
        let startDow = firstDay.getDay() - 1;
        if (startDow < 0) startDow = 6;
        const grid = [];
        for (let i = 0; i < startDow; i++) grid.push(null);
        for (let d = 1; d <= daysInMonth; d++) grid.push(d);
        while (grid.length % 7 !== 0) grid.push(null);
        return grid;
    }, [currentMonth, currentYear]);

    const selectedSessions = selectedDate ? getSessionsForDay(selectedDate) : [];

    if (isMobile) {
        const mobileDow = mobileDate.getDay();
        const mobileDayName = DAYS_FULL[mobileDow];
        const mobileMonthName = MONTH_NAMES[mobileDate.getMonth()];
        return (
            <div>
                <CategoryFilter categories={categories} sessions={sessions} filterCat={filterCat} setFilterCat={setFilterCat} isMobile={true} />
                <div style={{ textAlign: 'center', marginBottom: 16 }}>
                    <div style={{ fontSize: 14, fontWeight: 600, color: 'var(--wp--preset--color--primary, #7C3AED)', textTransform: 'uppercase', letterSpacing: '0.06em', marginBottom: 4 }}>{mobileDayName}</div>
                    <div style={{ fontSize: 28, fontWeight: 700, color: '#1A1A1A', lineHeight: 1.2, fontFamily: "'Lexend', sans-serif" }}>
                        {mobileMonthName} {mobileDate.getDate()}, {mobileDate.getFullYear()}
                    </div>
                    {isMobileToday && <div style={{ fontSize: 11, fontWeight: 600, color: '#2E7D32', marginTop: 4 }}>Today</div>}
                </div>
                <div style={{ display: 'flex', justifyContent: 'space-between', alignItems: 'center', marginBottom: 20, gap: 8 }}>
                    <button onClick={prevDay} style={{ flex: 1, padding: '10px', border: '1px solid #ddd', borderRadius: 6, background: '#fff', cursor: 'pointer', fontSize: 13, fontWeight: 600, color: '#555', fontFamily: "'Lexend', sans-serif", textAlign: 'center' }}>← Previous</button>
                    {!isMobileToday && <button onClick={goToTodayMobile} style={{ padding: '10px 16px', border: '1px solid var(--wp--preset--color--primary, #7C3AED)', borderRadius: 6, background: '#fff', cursor: 'pointer', fontSize: 12, fontWeight: 600, color: 'var(--wp--preset--color--primary, #7C3AED)', fontFamily: "'Lexend', sans-serif" }}>Today</button>}
                    <button onClick={nextDay} style={{ flex: 1, padding: '10px', border: '1px solid #ddd', borderRadius: 6, background: '#fff', cursor: 'pointer', fontSize: 13, fontWeight: 600, color: '#555', fontFamily: "'Lexend', sans-serif", textAlign: 'center' }}>Next →</button>
                </div>
                {mobileDow === 0 ? (
                    <div style={{ textAlign: 'center', padding: '40px 20px', color: '#6b6b6b', fontSize: 14 }}>No classes on Sundays.</div>
                ) : mobileSessions.length === 0 ? (
                    <div style={{ textAlign: 'center', padding: '40px 20px', color: '#6b6b6b', fontSize: 14 }}>No classes on {mobileDayName}{filterCat !== 'All' ? ` for ${filterCat}` : ''}.</div>
                ) : (
                    <div style={{ display: 'flex', flexDirection: 'column', gap: 10 }}>
                        <div style={{ fontSize: 12, color: '#666', marginBottom: 4 }}>{mobileSessions.length} class{mobileSessions.length !== 1 ? 'es' : ''}{filterCat !== 'All' ? ` in ${filterCat}` : ''}</div>
                        {mobileSessions.map((s, i) => <SessionCard key={i} s={s} compact={true} />)}
                    </div>
                )}
            </div>
        );
    }

    return (
        <div>
            <CategoryFilter categories={categories} sessions={sessions} filterCat={filterCat} setFilterCat={setFilterCat} isMobile={false} />
            <div style={{ display: 'flex', alignItems: 'center', justifyContent: 'space-between', marginBottom: 16 }}>
                <button onClick={prevMonth} style={{ padding: '8px 16px', border: '1px solid #ddd', borderRadius: 6, background: '#fff', cursor: 'pointer', fontSize: 13, fontWeight: 600, color: '#555', fontFamily: "'Lexend', sans-serif" }}>← Previous</button>
                <div style={{ display: 'flex', alignItems: 'center', gap: 12 }}>
                    <h3 style={{ margin: 0, fontSize: 20, fontWeight: 700, color: '#1A1A1A', fontFamily: "'Lexend', sans-serif" }}>{MONTH_NAMES[currentMonth]} {currentYear}</h3>
                    <button onClick={goToToday} style={{ padding: '4px 12px', border: '1px solid var(--wp--preset--color--primary, #7C3AED)', borderRadius: 4, background: '#fff', cursor: 'pointer', fontSize: 11, fontWeight: 600, color: 'var(--wp--preset--color--primary, #7C3AED)', fontFamily: "'Lexend', sans-serif" }}>Today</button>
                </div>
                <button onClick={nextMonth} style={{ padding: '8px 16px', border: '1px solid #ddd', borderRadius: 6, background: '#fff', cursor: 'pointer', fontSize: 13, fontWeight: 600, color: '#555', fontFamily: "'Lexend', sans-serif" }}>Next →</button>
            </div>
            <div style={{ fontSize: 12, color: '#666', margin: '0 0 8px', textAlign: 'center' }}>Click any day to see all of its classes.</div>
            <div style={{ border: '1px solid #e0e0e0', borderRadius: 8, overflow: 'hidden' }}>
                <div style={{ display: 'grid', gridTemplateColumns: 'repeat(7, 1fr)', background: '#f8f8f8', borderBottom: '1px solid #e0e0e0' }}>
                    {CAL_DAYS.map(d => (
                        <div key={d} style={{ padding: '10px 4px', textAlign: 'center', fontSize: 12, fontWeight: 700, color: '#666', textTransform: 'uppercase', letterSpacing: '0.04em', fontFamily: "'Lexend', sans-serif" }}>{d}</div>
                    ))}
                </div>
                <div style={{ display: 'grid', gridTemplateColumns: 'repeat(7, 1fr)' }}>
                    {calendarDays.map((day, idx) => {
                        const daySessions = day ? getSessionsForDay(day) : [];
                        const isSelected = day && selectedDate === day;
                        const today = isToday(day);
                        const isSunday = day && new Date(currentYear, currentMonth, day).getDay() === 0;
                        return (
                            <div key={idx} onClick={() => day && daySessions.length > 0 && setSelectedDate(day)}
                                title={day && daySessions.length > 0 ? 'Click to see all classes on this day' : undefined}
                                role={day && daySessions.length > 0 ? 'button' : undefined}
                                tabIndex={day && daySessions.length > 0 ? 0 : undefined}
                                onKeyDown={(e) => { if ((e.key === 'Enter' || e.key === ' ') && day && daySessions.length > 0) { e.preventDefault(); setSelectedDate(day); } }}
                                onMouseEnter={(e) => { if (day && daySessions.length > 0 && !isSelected) e.currentTarget.style.background = '#FFF0F6'; }}
                                onMouseLeave={(e) => { if (day && daySessions.length > 0 && !isSelected) e.currentTarget.style.background = today ? '#FFFDE7' : '#fff'; }}
                                style={{
                                minHeight: 90, padding: '4px 6px',
                                borderRight: (idx + 1) % 7 !== 0 ? '1px solid #f0f0f0' : 'none',
                                borderBottom: idx < calendarDays.length - 7 ? '1px solid #f0f0f0' : 'none',
                                background: isSelected ? '#FFF0F6' : today ? '#FFFDE7' : isSunday || !day ? '#fafafa' : '#fff',
                                cursor: day && daySessions.length > 0 ? 'pointer' : 'default', transition: 'background 0.15s', position: 'relative',
                            }}>
                                {day && (<>
                                    <div style={{ fontSize: 13, fontWeight: today ? 800 : 500, color: today ? 'var(--wp--preset--color--primary, #7C3AED)' : isSunday ? '#bbb' : '#444', marginBottom: 4, display: 'flex', alignItems: 'center', gap: 4 }}>
                                        {today ? (<span style={{ display: 'inline-flex', alignItems: 'center', justifyContent: 'center', width: 24, height: 24, borderRadius: '50%', background: 'var(--wp--preset--color--primary, #7C3AED)', color: '#fff', fontSize: 12, fontWeight: 700 }}>{day}</span>) : day}
                                        {daySessions.length > 0 && <span style={{ fontSize: 10, color: '#6b6b6b', fontWeight: 400 }}>({daySessions.length})</span>}
                                    </div>
                                    {daySessions.slice(0, 3).map((s, j) => {
                                        const colors = colorsOf(s.category, { bg: '#f5f5f5', border: '#ccc', text: '#666' });
                                        return (<div key={j} style={{ fontSize: 10, padding: '1px 5px', marginBottom: 2, borderRadius: 3, background: colors.bg, color: colors.text, fontWeight: 600, whiteSpace: 'nowrap', overflow: 'hidden', textOverflow: 'ellipsis', borderLeft: `2px solid ${colors.border}` }}>{formatTimeShort(s.start_time)} {s.title}</div>);
                                    })}
                                    {daySessions.length > 0 && <div style={{ fontSize: 10, color: 'var(--wp--preset--color--primary, #7C3AED)', fontWeight: 600, marginTop: 2 }}>{daySessions.length > 3 ? `+${daySessions.length - 3} more · ` : ''}View all</div>}
                                </>)}
                            </div>
                        );
                    })}
                </div>
            </div>
            {selectedDate && (
                <DayModal
                    title={`${DAYS_FULL[new Date(currentYear, currentMonth, selectedDate).getDay()]}, ${MONTH_NAMES[currentMonth]} ${selectedDate}`}
                    sessions={selectedSessions}
                    onClose={() => setSelectedDate(null)}
                />
            )}
        </div>
    );
}

// Month view: clicking a day opens its classes in a window in the middle of the screen (Oct 2026).
// Before, the list appeared below the whole calendar, out of sight, so the click looked dead.
function DayModal({ title, sessions, onClose }) {
    useEffect(() => {
        const onKey = (e) => { if (e.key === 'Escape') onClose(); };
        document.addEventListener('keydown', onKey);
        const prev = document.body.style.overflow;
        document.body.style.overflow = 'hidden';
        return () => { document.removeEventListener('keydown', onKey); document.body.style.overflow = prev; };
    }, [onClose]);
    const modal = (
        <div onClick={onClose} role="presentation" style={{
            position: 'fixed', inset: 0, zIndex: 2147483000, background: 'rgba(30,20,26,0.55)',
            display: 'flex', alignItems: 'center', justifyContent: 'center', padding: 20,
        }}>
            <div role="dialog" aria-modal="true" aria-label={title} onClick={(e) => e.stopPropagation()} style={{
                width: '100%', maxWidth: 720, maxHeight: '85vh', display: 'flex', flexDirection: 'column',
                background: '#fff', borderRadius: 12, overflow: 'hidden', boxShadow: '0 24px 60px rgba(0,0,0,0.3)',
                fontFamily: "'Lexend', sans-serif",
            }}>
                <div style={{ padding: '16px 20px', borderBottom: '1px solid #eee', display: 'flex', justifyContent: 'space-between', alignItems: 'center', gap: 12 }}>
                    <div>
                        <div style={{ fontSize: 18, fontWeight: 700, color: '#1A1A1A' }}>{title}</div>
                        <div style={{ fontSize: 13, color: '#666', marginTop: 2 }}>{sessions.length} class{sessions.length !== 1 ? 'es' : ''}</div>
                    </div>
                    <button onClick={onClose} autoFocus aria-label="Close" style={{
                        border: '1.5px solid #ddd', background: '#fff', borderRadius: 999, padding: '8px 16px',
                        fontSize: 13, fontWeight: 600, color: '#555', cursor: 'pointer', fontFamily: "'Lexend', sans-serif",
                    }}>✕ Close</button>
                </div>
                <div style={{ overflowY: 'auto', padding: '14px 16px 18px', background: '#FBF7F9' }}>
                    {sessions.length === 0 ? (
                        <div style={{ padding: 30, textAlign: 'center', color: '#6b6b6b', fontSize: 13 }}>No classes on this date.</div>
                    ) : (
                        <div style={{ display: 'flex', flexDirection: 'column', gap: 10 }}>
                            {sessions.map((s, i) => <SessionCard key={i} s={s} compact={false} />)}
                        </div>
                    )}
                </div>
            </div>
        </div>
    );
    return ReactDOM.createPortal(modal, document.body);
}

function ScheduleApp() {
    const [sessions, setSessions] = useState([]);
    const [loading, setLoading] = useState(true);
    const isMobile = useIsMobile();

    const el = document.getElementById('sentry-schedule-app');
    const config = el && el.dataset.config ? JSON.parse(el.dataset.config) : {};
    const initialView = config.view === 'month' ? 'month' : 'week';
    const [view, setView] = useState(initialView);
    // 1.10.8: category="Ballet" starts the schedule on that style (any capitalisation); visitors can still pick All
    const wantCat = String(config.category || '').trim().toLowerCase();
    const startCat = wantCat ? (([...new Set(sessions.map(s => s.category).filter(Boolean))].find(c => c.toLowerCase() === wantCat)) || 'All') : 'All';

    useEffect(() => {
        fetch(API_BASE + 'schedule', { headers: { 'X-WP-Nonce': NONCE } })
            .then(r => r.json())
            .then(data => {
                setSessions(data.map(s => ({
                    ...s,
                    dayName: DAY_MAP[s.day_of_week] || '',
                    dayNum: parseInt(s.day_of_week),
                    timeDisplay: formatTime(s.start_time) + '\u2013' + formatTime(s.end_time),
                    spotsLeft: parseInt(s.max_capacity) - parseInt(s.current_enrolled),
                    isFull: parseInt(s.current_enrolled) >= parseInt(s.max_capacity),
                    ageRange: (!s.age_max || parseInt(s.age_max) >= 99) ? `Ages ${parseInt(s.age_min) || 0}+` : s.age_min == s.age_max ? `Age ${s.age_min}` : `Ages ${s.age_min}\u2013${s.age_max}`, // 1.22.1: no upper age shows as 18+, not 18-null
                })));
                setLoading(false);
            })
            .catch(() => setLoading(false));
    }, []);

    if (loading) {
        return <div className="sentry-app-loading" style={{ textAlign: 'center', padding: 40, color: '#666', fontFamily: "'Lexend', sans-serif" }}>Loading schedule...</div>;
    }

    return (
        <div style={{ fontFamily: "'Lexend', sans-serif", maxWidth: "none", margin: '0 auto' }}>
            {!isMobile && (
                <div style={{ display: 'flex', justifyContent: 'flex-end', marginBottom: 16, gap: 4 }}>
                    <button onClick={() => setView('week')} style={{
                        padding: '6px 16px', fontSize: 12, fontWeight: 600, cursor: 'pointer',
                        fontFamily: "'Lexend', sans-serif", borderRadius: '4px 0 0 4px',
                        border: `1px solid ${view === 'week' ? 'var(--wp--preset--color--primary, #7C3AED)' : '#ddd'}`,
                        background: view === 'week' ? 'var(--wp--preset--color--primary, #7C3AED)' : '#fff',
                        color: view === 'week' ? '#fff' : '#666',
                    }}>Week</button>
                    <button onClick={() => setView('month')} style={{
                        padding: '6px 16px', fontSize: 12, fontWeight: 600, cursor: 'pointer',
                        fontFamily: "'Lexend', sans-serif", borderRadius: '0 4px 4px 0',
                        border: `1px solid ${view === 'month' ? 'var(--wp--preset--color--primary, #7C3AED)' : '#ddd'}`,
                        background: view === 'month' ? 'var(--wp--preset--color--primary, #7C3AED)' : '#fff',
                        color: view === 'month' ? '#fff' : '#666',
                    }}>Month</button>
                </div>
            )}
            {view === 'week' ? <WeekView sessions={sessions} startCat={startCat} /> : <MonthView sessions={sessions} startCat={startCat} />}
            <div style={{ textAlign: 'center', marginTop: 24, fontSize: 12, color: '#6b6b6b' }}>
                Classes marked with * require teacher recommendation or audition. Questions? Call {STUDIO_PHONE}
            </div>
        </div>
    );
}

const mountEl = document.getElementById('sentry-schedule-app');
if (mountEl) {
    // React 18+ (WordPress 6.2+, the plugin's minimum) mounts with createRoot.
    ReactDOM.createRoot(mountEl).render(<ScheduleApp />);
}
