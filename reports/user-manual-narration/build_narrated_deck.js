// Narrated user-manual deck built from docs/user-guide/am/*.md
const fs = require('fs');
const path = require('path');
const pptxgen = require('pptxgenjs');

const SRC = 'C:/Users/Erkis/Documents/GitHub/EUISIS/docs/user-guide/am';
const OUT = process.argv[2] || 'deck.pptx';

const BLUE = '1F4E9A', ORANGE = 'E87722', INK = '1F2733', MUTED = '5B6573', TINT = 'EEF3FA', WHITE = 'FFFFFF';
const HF = 'Ebrima', BF = 'Nyala';

// ---------- text helpers ----------
const clean = s => s
  .replace(/\[([^\]]+)\]\([^)]*\)/g, '$1')
  .replace(/\*\*/g, '').replace(/`/g, '')
  .replace(/ሲስተሙ/g, 'ሥርዓቱ').replace(/ሲስተም/g, 'ሥርዓት')
  .replace(/\s+/g, ' ').trim();
const endStop = s => (s = s.trim().replace(/[.:፡;]$/, ''), /[።?!፧]$/.test(s) ? s : s + '።');
const noStop = s => s.trim().replace(/[።.]$/, '');

// ---------- markdown parsing ----------
function parse(file) {
  const lines = fs.readFileSync(path.join(SRC, file), 'utf8').split(/\r?\n/);
  const m = { file, title: '', who: '', purpose: '', intro: [], sections: [] };
  let sec = null, task = null, table = null;
  const push = b => { (sec ? sec.blocks : m.intro).push(b); };
  const endTable = () => { table = null; };
  for (const raw of lines) {
    const l = raw.replace(/\s+$/, '');
    if (/^# /.test(l)) { m.title = clean(l.slice(2)); continue; }
    if (/^## /.test(l)) { endTable(); task = null; sec = { heading: clean(l.slice(3)), blocks: [] }; m.sections.push(sec); continue; }
    if (/^\|/.test(l)) {
      const cells = l.replace(/^\||\|$/g, '').split('|').map(c => clean(c));
      if (cells.every(c => /^:?-+:?$/.test(c))) continue;
      if (!table) { table = { type: 'table', head: cells, rows: [] }; push(table); }
      else table.rows.push(cells);
      task = null; continue;
    }
    endTable();
    if (!l.trim()) continue;
    let mm;
    if ((mm = l.match(/^\*\*ለማን[፡:]?\*\*\s*(.*)/))) { m.who = clean(mm[1]); continue; }
    if ((mm = l.match(/^\*\*ዓላማ[፡:]?\*\*\s*(.*)/))) { m.purpose = clean(mm[1]); continue; }
    if ((mm = l.match(/^(?:###\s+|\*\*)([^*]+?)(?:\*\*)?\s*$/)) && !/^\*\*.*\*\*.+/.test(l)) {
      task = { type: 'task', title: clean(mm[1]).replace(/[፡:]$/, ''), steps: [] }; push(task); continue;
    }
    if ((mm = l.match(/^\d+\.\s+(.*)/))) {
      if (!task) { task = { type: 'task', title: '', steps: [] }; push(task); }
      task.steps.push(clean(mm[1])); continue;
    }
    if ((mm = l.match(/^\s{2,}-\s+(.*)/))) {
      const blocks = sec ? sec.blocks : m.intro; const last = blocks[blocks.length - 1];
      if (last && last.type === 'task' && last.steps.length) last.steps[last.steps.length - 1] += ' ' + clean(mm[1]);
      else if (last && last.type === 'bullet') last.text += ' ' + clean(mm[1]);
      continue;
    }
    if ((mm = l.match(/^-\s+(.*)/))) { task = null; push({ type: 'bullet', text: clean(mm[1]) }); continue; }
    task = null;
    push({ type: 'para', text: clean(l.replace(/^>\s*/, '')) });
  }
  return m;
}

// ---------- groups (from the guide's own README) ----------
function groups() {
  const all = fs.readdirSync(SRC).filter(f => /^\d\d-.*\.md$/.test(f)).sort();
  const pick = nums => nums.map(n => all.find(f => f.startsWith(n + '-'))).filter(Boolean);
  const res = [
    { name: 'መግቢያና ለእያንዳንዱ ሠራተኛ', files: pick(['00', '01', '23']) },
    { name: 'የሰው ሀብት አስተዳደር', files: pick(['02', '03', '04', '05', '06', '07', '08', '09', '10', '11', '12', '13', '14']) },
    { name: 'የአገልግሎት አሰጣጥ', files: pick(['15', '16', '17', '18', '19', '20']) },
    { name: 'ለአመራር', files: pick(['21', '22']) },
    { name: 'ለአስተዳዳሪዎች', files: pick(['24', '25']) },
    { name: 'ለሕዝብ (ያለመግባት)', files: pick(['26']) },
  ];
  const seen = new Set(res.flatMap(g => g.files));
  const rest = all.filter(f => !seen.has(f));
  if (rest.length) res.push({ name: 'በቅርቡ የተጨመሩ ሞጁሎች', files: rest });
  return res;
}

// ---------- size estimation ----------
const CPI = 8.8; // Ethiopic chars per inch at 15pt Nyala (measured ~9.7)
const LH = 0.3;
const lines = (s, w, pt = 15) => Math.max(1, Math.ceil((s.length * pt / 15) / (CPI * w)));
const h = (s, w, pt = 15) => lines(s, w, pt) * LH * pt / 15;

// ---------- deck ----------
const pres = new pptxgen();
pres.layout = 'LAYOUT_WIDE';
pres.title = 'አገልጋይ · የአጠቃቀም መመሪያ በትረካ';
pres.author = 'የአዲስ አበባ ከተማ አስተዳደር ፐብሊክ ሰርቪስና የሰው ሀብት ልማት ቢሮ';
pres.theme = { headFontFace: HF, bodyFontFace: BF };

pres.defineSlideMaster({
  title: 'CONTENT', background: { color: WHITE },
  objects: [{ text: { text: 'አገልጋይ · የአጠቃቀም መመሪያ በትረካ', options: { x: 0.6, y: 7.0, w: 6, h: 0.3, fontFace: BF, fontSize: 11, color: MUTED, margin: 0 } } }],
  slideNumber: { x: 12.0, y: 6.98, w: 0.8, h: 0.32, fontFace: HF, fontSize: 10, color: BLUE, align: 'right' },
});
pres.defineSlideMaster({ title: 'DARK', background: { color: BLUE } });

let section = '';
const speak = t => t.replace(/\s*›\s*/g, ' ከዚያም ').replace(/\s+\/\s+|(?<=[ሀ-፿])\/(?=[ሀ-፿])/g, ' ወይም ').replace(/\s*—\s*/g, '፣ ');
const add = (master) => { const s = pres.addSlide({ masterName: master, sectionTitle: section }); const n = s.addNotes.bind(s); s.addNotes = t => n(speak(t)); return s; };
const T = (s, text, o) => s.addText(text, Object.assign({ isTextBox: true, fontFace: BF, color: INK, fontSize: 17, valign: 'top', margin: 0 }, o));

function header(s, kicker, title) {
  T(s, kicker, { x: 0.6, y: 0.35, w: 12, h: 0.35, fontSize: 14, color: ORANGE, fontFace: HF, bold: true });
  T(s, title, { x: 0.6, y: 0.72, w: 12.1, h: 0.75, fontSize: 28, color: BLUE, fontFace: HF, bold: true, valign: 'middle' });
}
const circle = (s, x, y, d, fill, text, fs = 14) => {
  s.addShape(pres.shapes.OVAL, { x, y, w: d, h: d, fill: { color: fill }, line: { color: fill } });
  T(s, text, { x, y, w: d, h: d, align: 'center', valign: 'middle', color: WHITE, fontFace: HF, bold: true, fontSize: fs });
};

// ---------- narration builders ----------
const ORD = ['መጀመሪያ', 'ሁለተኛ', 'ሦስተኛ', 'አራተኛ', 'አምስተኛ', 'ስድስተኛ', 'ሰባተኛ', 'ስምንተኛ'];
function narrRow(head, row) {
  const first = row[0];
  const lead = /^ገጽ/.test(head[0]) ? `«${first}» የሚለው ገጽ፦ ` : `«${first}»፦ `;
  const rest = row.slice(1).map((c, i) => (row.length > 2 && head[i + 1] ? `${noStop(head[i + 1])}፦ ${endStop(c)}` : endStop(c)));
  return lead + rest.join(' ');
}
function narrTask(t) {
  const steps = t.steps.map((st, i) => `${ORD[i] || (i + 1) + 'ኛ'}፣ ${endStop(st)}`).join(' ');
  if (!t.title) return steps;
  return t.steps.length ? `«${noStop(t.title)}» እንዴት ይከናወናል? ${steps}` : endStop(t.title);
}

// ---------- slide renderers (flow) ----------
const AREA_Y = 1.7, AREA_B = 6.8, GAP = 0.16, FS = 17;

function measure(el, fs) {
  if (el.kind === 'row') return Math.max(h(el.head, 1.8, fs - 1), h(el.body, 8.3, fs)) + 0.26;
  if (el.kind === 'task') {
    const t = el.t;
    const th = t.title ? Math.max(0.5, h(t.title, 10.9, fs)) + 0.12 : 0.1;
    return 0.2 + th + t.steps.reduce((a, st) => a + h(st, 11.0, fs - 1) + 0.07, 0) + 0.15;
  }
  return Math.max(0.4, h(el.text, 11.3, fs)) + 0.02;
}

function draw(s, el, y, fs) {
  const H = el.hh;
  if (el.kind === 'row') {
    s.addShape(pres.shapes.ROUNDED_RECTANGLE, { x: 0.6, y, w: 12.1, h: H, fill: { color: TINT }, line: { color: TINT }, rectRadius: 0.08 });
    T(s, el.head, { x: 0.8, y: y + 0.12, w: 3.1, h: H - 0.2, bold: true, color: BLUE, fontFace: HF, fontSize: fs - 2 });
    T(s, el.body, { x: 4.15, y: y + 0.12, w: 8.35, h: H - 0.2, fontSize: fs });
  } else if (el.kind === 'task') {
    const t = el.t;
    s.addShape(pres.shapes.ROUNDED_RECTANGLE, { x: 0.6, y, w: 12.1, h: H, fill: { color: WHITE }, line: { color: 'D5DDEA', width: 1 }, rectRadius: 0.1,
      shadow: { type: 'outer', color: '1F4E9A', opacity: 0.12, blur: 6, offset: 2, angle: 90 } });
    let yy = y + 0.2;
    if (t.title) {
      circle(s, 0.8, yy, 0.5, ORANGE, String(el.n));
      const th = Math.max(0.5, h(t.title, 10.9, fs));
      T(s, t.title, { x: 1.5, y: yy, w: 10.9, h: th, bold: true, color: BLUE, fontFace: HF, fontSize: fs - 2, valign: 'middle' });
      yy += th + 0.12;
    } else yy += 0.05;
    if (t.steps.length) {
      const runs = t.steps.map((st, j) => ({ text: st, options: { bullet: { type: 'number' }, breakLine: j < t.steps.length - 1, paraSpaceAfter: 4 } }));
      T(s, runs, { x: 1.0, y: yy, w: 11.4, h: y + H - yy - 0.05, fontSize: fs - 1 });
    }
  } else {
    if (el.rule) circle(s, 0.6, y + 0.03, 0.4, ORANGE, '!', 13);
    else if (el.kind === 'bullet') circle(s, 0.72, y + 0.14, 0.17, BLUE, '', 8);
    T(s, el.text, { x: el.kind === 'para' ? 0.6 : 1.25, y: y + 0.03, w: el.kind === 'para' ? 12.1 : 11.4, h: H - 0.08, fontSize: fs,
      color: INK });
  }
}

const shortT = x => x.length > 22 ? x.replace(/\s*\([^)]*\)\s*/g, ' ').trim() : x;
function moduleSlides(m, num) {
  const kicker = `${num} · ${m.short}`;
  const els = [];
  for (const sec of m.sections) {
    if (!sec.blocks.length) continue;
    const rules = /ደን[ብቦ]|ማወቅ ያለብዎት/.test(sec.heading);
    els.push({ kind: 'head', text: sec.heading, sec: sec.heading,
      narr: rules ? `አሁን በ«${m.short}» ሞጁል ውስጥ ልብ ሊባሉ የሚገባቸውን ደንቦች እንመልከት።` : `ቀጥሎ «${shortT(sec.heading)}» የሚለውን ክፍል እንመልከት።` });
    let tn = 0;
    for (const b of sec.blocks) {
      if (b.type === 'table') {
        if (b.rows.length > 1) els[els.length - 1].kind === 'head' && (els[els.length - 1].narr += ` በዚህ ክፍል ${b.rows.length} ዋና ዋና ነጥቦች አሉ።`);
        for (const r of b.rows) els.push({ kind: 'row', sec: sec.heading, head: r[0], body: r.slice(1).filter(Boolean).join(' — '), narr: narrRow(b.head, r) });
      } else if (b.type === 'task') els.push({ kind: 'task', sec: sec.heading, t: b, n: ++tn, narr: narrTask(b) });
      else els.push({ kind: b.type, sec: sec.heading, text: b.text, rule: rules && b.type === 'bullet', narr: endStop(b.text) });
    }
  }
  const HEAD = 0.45;
  const paginate = F => {
    const pages = []; let cur = [], used = 0;
    els.forEach((el, i) => {
      let hh; el.hidden = false; el.fs = F;
      if (el.kind === 'head') {
        const next = els[i + 1];
        hh = HEAD;
        const need = hh + GAP + (next && next.kind !== 'head' ? measure(next, F) : 0);
        if (cur.length && used + need > AREA_B - AREA_Y) { pages.push(cur); cur = []; used = 0; }
      } else {
        hh = measure(el, F);
        if (hh > AREA_B - AREA_Y) { hh = measure(el, F - 2); el.fs = F - 2; }
        const tol = i === els.length - 1 ? 0.15 : 0;
        if (cur.some(e => e.kind !== 'head') && used + hh > AREA_B - AREA_Y + tol) { pages.push(cur); cur = []; used = 0; }
      }
      el.hh = hh;
      if (el.kind === 'head' && !cur.length) { el.hidden = true; }
      cur.push(el); used += el.hidden ? 0 : hh + GAP;
    });
    if (cur.length) pages.push(cur);
    return { pages, last: used };
  };
  let res = paginate(FS);
  if (res.pages.length > 1 && res.last < 1.6) {
    let improved = false;
    for (const F of [16, 15]) { const r = paginate(F); if (r.pages.length < res.pages.length) { res = r; improved = true; break; } }
    if (!improved) res = paginate(FS);
  }
  const pages = res.pages;
  pages.forEach(pg => {
    const s = add('CONTENT');
    const secs = [...new Set(pg.map(e => shortT(e.sec)))];
    const cont = pg[0].kind !== 'head';
    header(s, kicker, (secs.length > 2 ? secs.slice(0, 2).join(' · ') + ' …' : secs.join(' · ')) + (cont ? ' (ቀጣይ)' : ''));
    let y = AREA_Y;
    for (const el of pg) {
      if (el.hidden) continue;
      if (el.kind === 'head') {
        T(s, el.text, { x: 0.6, y: y + 0.04, w: 12.1, h: HEAD - 0.04, color: ORANGE, fontFace: HF, bold: true, fontSize: 17 });
      } else draw(s, el, y, el.fs || FS);
      y += el.hh + GAP;
    }
    s.addNotes([cont ? `የ«${shortT(pg[0].sec)}» ክፍልን ቀጣይ ነጥቦች እንመልከት።` : '', ...pg.map(e => e.narr)].filter(Boolean).join('\n\n'));
  });
}

function moduleOpener(m, num) {
  const s = add('CONTENT');
  s.background = { color: 'F5F8FC' };
  s.addShape(pres.shapes.ROUNDED_RECTANGLE, { x: 0.6, y: 0.6, w: 3.3, h: 3.3, fill: { color: BLUE }, line: { color: BLUE }, rectRadius: 0.2 });
  T(s, 'ሞጁል', { x: 0.6, y: 0.95, w: 3.3, h: 0.5, align: 'center', color: 'C9D7EE', fontFace: HF, fontSize: 18 });
  T(s, num, { x: 0.6, y: 1.4, w: 3.3, h: 1.6, align: 'center', valign: 'middle', color: WHITE, fontFace: HF, bold: true, fontSize: 80 });
  T(s, m.group, { x: 0.6, y: 4.15, w: 3.3, h: 0.9, align: 'center', color: ORANGE, fontFace: HF, bold: true, fontSize: 14 });
  T(s, m.short, { x: 4.4, y: 0.6, w: 8.3, h: 1.0, fontSize: 30, color: BLUE, fontFace: HF, bold: true, valign: 'middle', fit: 'shrink' });
  let y = 1.85;
  const card = (label, text) => {
    const hh = h(text, 7.8, 17) + 0.62;
    s.addShape(pres.shapes.ROUNDED_RECTANGLE, { x: 4.4, y, w: 8.3, h: hh, fill: { color: WHITE }, line: { color: 'D5DDEA', width: 1 }, rectRadius: 0.08 });
    T(s, label, { x: 4.65, y: y + 0.12, w: 7.8, h: 0.32, fontFace: HF, bold: true, color: ORANGE, fontSize: 13 });
    T(s, text, { x: 4.65, y: y + 0.45, w: 7.8, h: hh - 0.5 });
    y += hh + 0.2;
  };
  if (m.who) card('ለማን ነው?', m.who);
  const FALLBACK = {
    '00': 'ወደ ሥርዓቱ እንዴት በደህንነት እንደሚገቡ፣ የማያ ገጹን ክፍሎች፣ በሁሉም ገጾች የሚደጋገሙ ነገሮችንና እርዳታ የት እንደሚገኝ ያስተዋውቃል።',
    '27': 'ተቋማት ወቅታዊ ሪፖርታቸውን በሥርዓቱ አዘጋጅተው እንዲያቀርቡ፣ ቢሮው እንዲገመግምና የሁሉንም ተቋማት አፈጻጸም በአንድ ቦታ እንዲከታተል ያደርጋል።',
  };
  const purpose = m.purpose || FALLBACK[num] || (m.intro.find(b => b.type === 'para') || {}).text || '';
  if (purpose) card('ዓላማው ምንድን ነው?', purpose);
  const secs = m.sections.map(x => x.heading);
  if (y < 6.0 && secs.length) {
    T(s, 'በዚህ ሞጁል ውስጥ፦ ' + secs.join(' · '), { x: 4.4, y, w: 8.3, h: 6.8 - y, color: MUTED, fontSize: 14 });
  }
  const n = [`አሁን ወደ ${num}ኛው ሞጁል፣ ወደ «${m.short}» እንሸጋገራለን።`];
  if (m.who) n.push(`ይህ ሞጁል የተዘጋጀው ${noStop(m.who)} ነው።`);
  if (purpose) n.push(`የሞጁሉ ዓላማ፦ ${endStop(purpose)}`);
  if (secs.length) n.push(`በዚህ ሞጁል ውስጥ ${secs.map(x => `«${x}»`).join('፣ ')} የሚሉትን ክፍሎች በቅደም ተከተል እናያለን።`);
  s.addNotes(n.join(' '));
}

// ---------- build ----------
const G = groups();
const mods = {};
for (const g of G) for (const f of g.files) { const m = parse(f); m.group = g.name; m.num = f.slice(0, 2); m.short = m.title.replace(/^\d+\s*·\s*/, ''); mods[f] = m; }
const total = Object.keys(mods).filter(f => !f.startsWith('00')).length;

// cover
section = 'መግቢያ';
pres.addSection({ title: section });
{
  const s = add('DARK');
  T(s, 'የአዲስ አበባ ከተማ አስተዳደር ፐብሊክ ሰርቪስና የሰው ሀብት ልማት ቢሮ', { x: 0.8, y: 0.7, w: 11.7, h: 0.5, color: 'C9D7EE', fontFace: HF, fontSize: 16 });
  T(s, 'አገልጋይ', { x: 0.8, y: 1.9, w: 11.7, h: 1.3, color: WHITE, fontFace: HF, bold: true, fontSize: 66 });
  T(s, 'የተቀናጀ የሠራተኛ አስተዳደርና አገልግሎት ሥርዓት (አገልጋይ)', { x: 0.8, y: 3.2, w: 11.7, h: 0.6, color: 'C9D7EE', fontFace: HF, fontSize: 20 });
  s.addShape(pres.shapes.ROUNDED_RECTANGLE, { x: 0.8, y: 4.35, w: 7.6, h: 1.25, fill: { color: ORANGE }, line: { color: ORANGE }, rectRadius: 0.12 });
  T(s, 'የአጠቃቀም መመሪያ በትረካ', { x: 1.05, y: 4.45, w: 7.2, h: 0.6, color: WHITE, fontFace: HF, bold: true, fontSize: 28, valign: 'middle' });
  T(s, `እያንዳንዱ ሞጁል ምን ይዟል? ምን ይሠራል? · ${total} ሞጁሎች`, { x: 1.05, y: 5.05, w: 7.2, h: 0.45, color: WHITE, fontSize: 16 });
  s.addNotes('እንኳን ደህና መጣችሁ። ይህ ገለጻ የአገልጋይ፣ ማለትም የተቀናጀ የሠራተኛ አስተዳደርና አገልግሎት ሥርዓት የአጠቃቀም መመሪያን በትረካ መልክ ያቀርባል። መመሪያው የተዘጋጀው በአዲስ አበባ ከተማ አስተዳደር ፐብሊክ ሰርቪስና የሰው ሀብት ልማት ቢሮ ነው። በዚህ ገለጻ ' + total + ' የሥርዓቱን ሞጁሎች አንድ በአንድ እንመለከታለን። ለእያንዳንዱ ሞጁል ለማን እንደተዘጋጀ፣ ዓላማው ምን እንደሆነ፣ በውስጡ ምን ምን ገጾች እንዳሉ፣ ዋና ዋና ሥራዎች ደረጃ በደረጃ እንዴት እንደሚከናወኑ እና ልብ ሊባሉ የሚገባቸውን ደንቦች እናያለን።');
}
// how to use
{
  const s = add('CONTENT');
  header(s, 'ገለጻውን እንዴት እንጠቀምበት?', 'እያንዳንዱ ገጽ የራሱ ትረካ አለው');
  const cards = [
    ['1', 'ትረካውን ያንብቡ', 'የእያንዳንዱ ገጽ ሙሉ ማብራሪያ ከገጹ በታች ባለው የተናጋሪ ማስታወሻ (Notes) ውስጥ ተጽፏል። አሠልጣኙ ገጹን እያሳየ ማስታወሻውን ያነባል።'],
    ['2', 'ድምፅ ይቅዱ', 'በPowerPoint ውስጥ «Record» የሚለውን ተጠቅመው ማስታወሻውን በድምፅ በማንበብ ይቅዱ። ገለጻው ያለ አሠልጣኝ የሚታይ ትምህርት ይሆናል።'],
    ['3', 'በቪዲዮ ያጋሩ', 'ድምፁ ከተቀዳ በኋላ «Export › Create a Video» በማለት ገለጻውን ቪዲዮ አድርገው ለሠልጣኞች ማሰራጨት ይቻላል።'],
  ];
  cards.forEach(([n, t, b], k) => {
    const x = 0.6 + k * 4.13;
    s.addShape(pres.shapes.ROUNDED_RECTANGLE, { x, y: 1.9, w: 3.83, h: 4.2, fill: { color: TINT }, line: { color: TINT }, rectRadius: 0.12 });
    circle(s, x + 0.3, 2.2, 0.7, k === 0 ? ORANGE : BLUE, n, 20);
    T(s, t, { x: x + 0.3, y: 3.1, w: 3.3, h: 0.5, fontFace: HF, bold: true, color: BLUE, fontSize: 18 });
    T(s, b, { x: x + 0.3, y: 3.7, w: 3.3, h: 2.3 });
  });
  s.addNotes('ይህ ገለጻ በሁለት መንገድ መጠቀም ይቻላል። የመጀመሪያው፣ አሠልጣኙ ገጾቹን እያሳየ ከእያንዳንዱ ገጽ በታች ባለው የተናጋሪ ማስታወሻ ውስጥ የተጻፈውን ትረካ ማንበብ ነው። ሁለተኛው፣ ትረካውን በPowerPoint የድምፅ መቅጃ በማንበብ መቅዳትና ገለጻውን ቪዲዮ አድርጎ ለሠልጣኞች ማሰራጨት ነው። በዚህ መንገድ ሠልጣኞች በራሳቸው ጊዜ ደጋግመው ሊያዩት ይችላሉ።');
}
// agenda
{
  const s = add('CONTENT');
  header(s, 'የገለጻው ይዘት', `${G.length} ክፍሎች፣ ${total} ሞጁሎች`);
  const cols = 2, w = 5.9;
  G.forEach((g, k) => {
    const x = 0.6 + (k % cols) * (w + 0.3), y = 1.75 + Math.floor(k / cols) * 1.3;
    s.addShape(pres.shapes.ROUNDED_RECTANGLE, { x, y, w, h: 1.1, fill: { color: TINT }, line: { color: TINT }, rectRadius: 0.1 });
    circle(s, x + 0.2, y + 0.25, 0.6, k % 2 ? BLUE : ORANGE, String(k + 1), 18);
    T(s, g.name, { x: x + 1.0, y: y + 0.13, w: w - 1.2, h: 0.42, fontFace: HF, bold: true, color: BLUE, fontSize: 15 });
    T(s, 'ሞጁሎች ' + g.files.map(f => f.slice(0, 2)).join('፣ '), { x: x + 1.0, y: y + 0.58, w: w - 1.2, h: 0.4, color: MUTED, fontSize: 13 });
  });
  s.addNotes(`ገለጻው በ${G.length} ክፍሎች ተከፍሏል። ` + G.map((g, k) => `${ORD[k] || (k + 1) + 'ኛ'}፣ «${g.name}» ሲሆን ${g.files.map(f => `«${mods[f].short}»`).join('፣ ')} ${g.files.length > 1 ? 'የሚሉትን ሞጁሎች' : 'የሚለውን ሞጁል'} ይዟል።`).join(' '));
}

// groups and modules
G.forEach((g, gi) => {
  section = g.name;
  pres.addSection({ title: section });
  const s = add('DARK');
  T(s, `ክፍል ${gi + 1}`, { x: 0.8, y: 1.2, w: 6, h: 0.5, color: ORANGE, fontFace: HF, bold: true, fontSize: 20 });
  T(s, g.name, { x: 0.8, y: 1.75, w: 11.5, h: 1.1, color: WHITE, fontFace: HF, bold: true, fontSize: 40 });
  const list = g.files.map(f => ({ text: `${mods[f].num} · ${mods[f].short}`, options: { bullet: { code: '25A0' }, breakLine: true, paraSpaceAfter: 6 } }));
  list[list.length - 1].options.breakLine = false;
  const twoCol = list.length > 6;
  if (twoCol) {
    const half = Math.ceil(list.length / 2);
    const a = list.slice(0, half), b = list.slice(half);
    a[a.length - 1].options = Object.assign({}, a[a.length - 1].options, { breakLine: false });
    T(s, a, { x: 0.8, y: 3.2, w: 5.8, h: 3.8, color: 'E6EDF8', fontSize: 17 });
    T(s, b, { x: 6.8, y: 3.2, w: 5.8, h: 3.8, color: 'E6EDF8', fontSize: 17 });
  } else T(s, list, { x: 0.8, y: 3.2, w: 11.5, h: 3.8, color: 'E6EDF8', fontSize: 18 });
  s.addNotes(`${ORD[gi] || (gi + 1) + 'ኛ'}ው ክፍል «${g.name}» ነው። በዚህ ክፍል ውስጥ ${g.files.map(f => `«${mods[f].short}»`).join('፣ ')} ${g.files.length > 1 ? 'የሚሉትን ሞጁሎች' : 'የሚለውን ሞጁል'} እንመለከታለን።`);
  for (const f of g.files) {
    const m = mods[f];
    moduleOpener(m, m.num);
    moduleSlides(m, m.num);
  }
});

// closing
section = 'ማጠቃለያ';
pres.addSection({ title: section });
{
  const s = add('DARK');
  T(s, 'እናመሰግናለን!', { x: 0.8, y: 1.6, w: 11.7, h: 1.2, color: WHITE, fontFace: HF, bold: true, fontSize: 54 });
  T(s, 'ጥያቄ ሲኖርዎት፦ በሥርዓቱ ውስጥ «የድጋፍ ጥያቄዎች»ን ይጠቀሙ፣ ከላይኛው አሞሌ የአገልጋይ ረዳትን ይጠይቁ፣ ወይም የተቋምዎን የሥርዓት አስተባባሪ ያነጋግሩ።', { x: 0.8, y: 3.1, w: 11.2, h: 1.2, color: 'E6EDF8', fontSize: 20 });
  T(s, 'የተቀናጀ የሠራተኛ አስተዳደርና አገልግሎት ሥርዓት (አገልጋይ) · የአዲስ አበባ ከተማ አስተዳደር ፐብሊክ ሰርቪስና የሰው ሀብት ልማት ቢሮ', { x: 0.8, y: 6.3, w: 11.7, h: 0.5, color: 'C9D7EE', fontSize: 13 });
  s.addNotes(`በዚህ ገለጻ የአገልጋይን ${total} ሞጁሎች፣ እያንዳንዳቸው ምን እንደያዙና ምን እንደሚሠሩ ተመልክተናል። ምናሌው የሚያሳየው ፈቃድ ያለዎትን ገጽ ብቻ መሆኑን ያስታውሱ፤ አንድ ገጽ ካልታየዎት የተቋምዎን አስተዳዳሪ ይጠይቁ። ጥያቄ ሲኖርዎት በሥርዓቱ ውስጥ የድጋፍ ጥያቄ ያቅርቡ ወይም የአገልጋይ ረዳትን ይጠይቁ። ስለተከታተላችሁ እናመሰግናለን።`);
}

pres.writeFile({ fileName: OUT }).then(f => console.log('wrote', f, pres.slides.length, 'slides'));
