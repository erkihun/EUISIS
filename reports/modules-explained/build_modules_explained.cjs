// Agelgay: what each module contains and what it does (descriptive deck, no click steps)
const path = require('path');
const pptxgen = require('pptxgenjs');
const DIR = __dirname;
const OUT = process.argv[2] || path.join(DIR, 'modules.pptx');

const BLUE = '1F4E9A', ORANGE = 'E87722', INK = '1F2733', MUTED = '5B6573', TINT = 'EEF3FA', WHITE = 'FFFFFF', OTINT = 'FDF1E7';
const HF = 'Ebrima', BF = 'Nyala';
const FOOT = 'አገልጋይ · የሥርዓቱ ሞጁሎች ዝርዝር መግለጫ';

const INTRO = require(path.join(DIR, 'intro.json'));
// government-office wording for a few loan words in the body text
const gov = t => t.replace(/(?<!የእኔ )ዳሽቦርድ/g, 'ማጠቃለያ ገጽ').replace(/ፖርታል/g, 'መግቢያ ገጽ');
const mods = [].concat(...['c1', 'c2', 'c3'].map(f => require(path.join(DIR, f + '.json')))).map(m => Object.assign(m, {
  desc: INTRO[m.num].desc, benefits: INTRO[m.num].benefits,
  parts: m.parts.map(([a, b]) => [gov(a), gov(b)]), does: m.does.map(gov), rules: m.rules.map(gov),
}));
// strict module-number order; 23 joins 24 and 25 so every group is a continuous range
mods.sort((x, y) => Number(x.num) - Number(y.num));
for (const m of mods) if (['23', '24', '25'].includes(m.num)) m.group = 'የጋራ አገልግሎቶችና የሥርዓት አስተዳደር';
const groups = [];
for (const m of mods) {
  let g = groups.find(x => x.name === m.group);
  if (!g) groups.push(g = { name: m.group, mods: [] });
  g.mods.push(m);
}
const total = mods.filter(m => m.num !== '00').length;

// text height estimate (calibrated for Nyala)
const CPI = 8.8, LH = 0.3;
const lines = (s, w, pt) => Math.max(1, Math.ceil((s.length * pt / 15) / (CPI * (w - 0.3))));
const th = (s, w, pt) => lines(s, w, pt) * LH * pt / 15;
const endStop = s => (s = s.trim().replace(/[.:፡;]$/, ''), /[።?!፧]$/.test(s) ? s : s + '።');
const ORD = ['መጀመሪያ', 'ሁለተኛ', 'ሦስተኛ', 'አራተኛ', 'አምስተኛ', 'ስድስተኛ', 'ሰባተኛ', 'ስምንተኛ'];

const pres = new pptxgen();
pres.layout = 'LAYOUT_WIDE';
pres.title = 'አገልጋይ · የሥርዓቱ ሞጁሎች ዝርዝር መግለጫ';
pres.author = 'የአዲስ አበባ ከተማ አስተዳደር ፐብሊክ ሰርቪስና የሰው ሀብት ልማት ቢሮ';
pres.theme = { headFontFace: HF, bodyFontFace: BF };
pres.defineSlideMaster({
  title: 'CONTENT', background: { color: WHITE },
  objects: [{ text: { text: FOOT, options: { x: 0.6, y: 7.0, w: 7, h: 0.3, fontFace: BF, fontSize: 11, color: MUTED, margin: 0 } } }],
  slideNumber: { x: 12.0, y: 6.98, w: 0.8, h: 0.32, fontFace: HF, fontSize: 10, color: BLUE, align: 'right' },
});
pres.defineSlideMaster({ title: 'DARK', background: { color: BLUE } });

let section = '';
const add = master => pres.addSlide({ masterName: master, sectionTitle: section });
const T = (s, text, o) => s.addText(text, Object.assign({ isTextBox: true, fontFace: BF, color: INK, fontSize: 17, valign: 'top', margin: 0 }, o));
const header = (s, kicker, title) => {
  T(s, kicker, { x: 0.6, y: 0.35, w: 12, h: 0.35, fontSize: 14, color: ORANGE, fontFace: HF, bold: true });
  T(s, title, { x: 0.6, y: 0.72, w: 12.1, h: 0.75, fontSize: 28, color: BLUE, fontFace: HF, bold: true, valign: 'middle' });
};
const circle = (s, x, y, d, fill, text, fs = 14) => {
  s.addShape(pres.shapes.OVAL, { x, y, w: d, h: d, fill: { color: fill }, line: { color: fill } });
  T(s, text, { x, y, w: d, h: d, align: 'center', valign: 'middle', color: WHITE, fontFace: HF, bold: true, fontSize: fs });
};
const AREA_Y = 1.7, AREA_B = 6.8;

// ---- module slides ----
function opener(m) {
  const s = add('CONTENT');
  s.background = { color: 'F5F8FC' };
  s.addShape(pres.shapes.ROUNDED_RECTANGLE, { x: 0.6, y: 0.6, w: 3.3, h: 3.3, fill: { color: BLUE }, line: { color: BLUE }, rectRadius: 0.2 });
  T(s, m.num === '00' ? 'መግቢያ' : 'ሞጁል', { x: 0.6, y: 0.95, w: 3.3, h: 0.5, align: 'center', color: 'C9D7EE', fontFace: HF, fontSize: 18 });
  T(s, m.num, { x: 0.6, y: 1.4, w: 3.3, h: 1.6, align: 'center', valign: 'middle', color: WHITE, fontFace: HF, bold: true, fontSize: 80 });
  T(s, m.group, { x: 0.6, y: 4.15, w: 3.3, h: 0.9, align: 'center', color: ORANGE, fontFace: HF, bold: true, fontSize: 14 });
  T(s, m.title, { x: 4.4, y: 0.6, w: 8.3, h: 1.0, fontSize: 30, color: BLUE, fontFace: HF, bold: true, valign: 'middle', fit: 'shrink' });
  const BW = 7.8;
  let fs = 18;
  const need = f => (th(m.desc, BW, f) + 0.5) + 0.25 + 0.45 + m.benefits.reduce((x, t) => x + th(t, BW - 0.5, f) + 0.14, 0);
  while (fs > 14 && 1.85 + need(fs) > 6.8) fs--;
  let y = 1.85;
  const dh = th(m.desc, BW, fs) + 0.5;
  s.addShape(pres.shapes.ROUNDED_RECTANGLE, { x: 4.4, y, w: 8.3, h: dh, fill: { color: WHITE }, line: { color: 'D5DDEA', width: 1 }, rectRadius: 0.08 });
  T(s, m.desc, { x: 4.65, y: y + 0.25, w: BW, h: dh - 0.3, fontSize: fs });
  y += dh + 0.25;
  T(s, 'የሞጁሉ ፋይዳዎች', { x: 4.4, y, w: 8.3, h: 0.4, fontFace: HF, bold: true, color: ORANGE, fontSize: 16 });
  y += 0.5;
  m.benefits.forEach(t => {
    const hh = th(t, BW - 0.5, fs);
    s.addShape(pres.shapes.OVAL, { x: 4.45, y: y + 0.08, w: 0.2, h: 0.2, fill: { color: ORANGE }, line: { color: ORANGE } });
    T(s, t, { x: 4.95, y, w: BW - 0.5, h: hh, fontSize: fs });
    y += hh + 0.14;
  });
  s.addNotes([
    m.num === '00' ? 'በመጀመሪያ ስለ ሥርዓቱ አጠቃላይ ገጽታ እንመልከት።' : `አሁን ${Number(m.num)}ኛውን ሞጁል፣ «${m.title}»ን እንመለከታለን።`,
    m.desc, 'ሞጁሉ የሚያስገኛቸው ዋና ዋና ፋይዳዎች የሚከተሉት ናቸው።', ...m.benefits.map(endStop),
  ].join(' '));
}

function partsSlides(m) {
  const W = 5.95, TW = 5.45, GAPX = 0.3, GAPY = 0.2;
  const cardH = (p, fs) => 0.18 + 0.4 + th(p[1], TW, fs) + 0.16;
  // pack rows of 2 into pages
  const rows = [];
  for (let i = 0; i < m.parts.length; i += 2) rows.push(m.parts.slice(i, i + 2));
  let fs = 18;
  const rowH = (r, f) => Math.max(...r.map(p => cardH(p, f)));
  const totalH = f => rows.reduce((a, r) => a + rowH(r, f) + GAPY, -GAPY);
  while (fs > 14 && totalH(fs) > AREA_B - AREA_Y) fs--;
  const pages = []; let cur = [], used = 0;
  for (const r of rows) {
    const hh = rowH(r, fs);
    if (cur.length && used + hh > AREA_B - AREA_Y) { pages.push(cur); cur = []; used = 0; }
    cur.push(r); used += hh + GAPY;
  }
  pages.push(cur);
  let idx = 0;
  pages.forEach((pg, pi) => {
    const s = add('CONTENT');
    header(s, `${m.num} · ${m.title}`, 'የሞጁሉ ዋና ዋና ክፍሎች' + (pi ? ' (የቀጠለ)' : ''));
    let y = AREA_Y;
    const said = [];
    for (const r of pg) {
      const hh = rowH(r, fs);
      r.forEach((p, k) => {
        const x = 0.6 + k * (W + GAPX);
        idx++;
        s.addShape(pres.shapes.ROUNDED_RECTANGLE, { x, y, w: W, h: hh, fill: { color: TINT }, line: { color: TINT }, rectRadius: 0.1 });
        circle(s, x + 0.2, y + 0.18, 0.36, idx % 2 ? BLUE : ORANGE, String(idx), 12);
        T(s, p[0], { x: x + 0.7, y: y + 0.16, w: W - 0.9, h: 0.4, fontFace: HF, bold: true, color: BLUE, fontSize: 15, valign: 'middle' });
        T(s, p[1], { x: x + 0.3, y: y + 0.62, w: TW, h: hh - 0.7, fontSize: fs });
        said.push(`«${p[0]}»፦ ${endStop(p[1])}`);
      });
      y += hh + GAPY;
    }
    s.addNotes((pi ? 'የሞጁሉን ሌሎች ክፍሎች እንመልከት። ' : `«${m.title}» ሞጁል የሚከተሉትን ዋና ዋና ክፍሎች ያካትታል። `) + said.join(' '));
  });
}

function doesSlide(m) {
  const s = add('CONTENT');
  header(s, `${m.num} · ${m.title}`, 'የአሠራር ሂደትና መርሆዎች');
  const LW = 7.35, RX = 8.35, RW = 4.35;
  // left: numbered flow
  let fs = 18;
  const stepsH = f => m.does.reduce((a, t) => a + Math.max(0.5, th(t, LW - 0.75, f)) + 0.2, -0.2);
  const rulesH = f => 0.55 + m.rules.reduce((a, t) => a + th(t, RW - 0.9, f) + 0.16, 0);
  while (fs > 13 && (stepsH(fs) > AREA_B - AREA_Y - 0.4 || rulesH(fs) > AREA_B - AREA_Y)) fs--;
  T(s, 'የአሠራር ሂደት', { x: 0.6, y: AREA_Y, w: LW, h: 0.35, fontFace: HF, bold: true, color: ORANGE, fontSize: 15 });
  let y = AREA_Y + 0.45;
  const n = m.does.length;
  m.does.forEach((t, k) => {
    const hh = Math.max(0.5, th(t, LW - 0.75, fs));
    if (k < n - 1) s.addShape(pres.shapes.LINE, { x: 0.82, y: y + 0.44, w: 0, h: hh + 0.2 - 0.44 + 0.02, line: { color: 'C9D7EE', width: 2 } });
    circle(s, 0.6, y, 0.44, BLUE, String(k + 1), 14);
    T(s, t, { x: 1.3, y: y + 0.04, w: LW - 0.75, h: hh, fontSize: fs });
    y += hh + 0.2;
  });
  // right: rules
  const rh = Math.min(AREA_B - AREA_Y, rulesH(fs) + 0.1);
  s.addShape(pres.shapes.ROUNDED_RECTANGLE, { x: RX, y: AREA_Y, w: RW, h: rh, fill: { color: OTINT }, line: { color: OTINT }, rectRadius: 0.1 });
  T(s, 'የአሠራር መርሆዎች', { x: RX + 0.25, y: AREA_Y + 0.15, w: RW - 0.5, h: 0.35, fontFace: HF, bold: true, color: ORANGE, fontSize: 15 });
  let ry = AREA_Y + 0.6;
  m.rules.forEach(t => {
    const hh = th(t, RW - 0.9, fs);
    circle(s, RX + 0.25, ry + 0.02, 0.3, ORANGE, '!', 12);
    T(s, t, { x: RX + 0.68, y: ry, w: RW - 0.9, h: hh, fontSize: fs });
    ry += hh + 0.16;
  });
  s.addNotes(`ሞጁሉ ሥራውን እንደሚከተለው ያከናውናል። ` + m.does.map((t, k) => `${ORD[k]}፣ ${endStop(t)}`).join(' ') +
    ` በዚህ ሞጁል ውስጥ የሚከተሉት የአሠራር መርሆዎች ተፈጻሚ ይሆናሉ። ` + m.rules.map(endStop).join(' '));
}

// ---- cover ----
section = 'መግቢያ';
pres.addSection({ title: section });
{
  const s = add('DARK');
  T(s, 'የአዲስ አበባ ከተማ አስተዳደር ፐብሊክ ሰርቪስና የሰው ሀብት ልማት ቢሮ', { x: 0.8, y: 0.7, w: 11.7, h: 0.5, color: 'C9D7EE', fontFace: HF, fontSize: 16 });
  T(s, 'አገልጋይ', { x: 0.8, y: 1.9, w: 11.7, h: 1.3, color: WHITE, fontFace: HF, bold: true, fontSize: 66 });
  T(s, 'የተቀናጀ የሠራተኛ አስተዳደርና አገልግሎት ሥርዓት (አገልጋይ)', { x: 0.8, y: 3.2, w: 11.7, h: 0.6, color: 'C9D7EE', fontFace: HF, fontSize: 20 });
  s.addShape(pres.shapes.ROUNDED_RECTANGLE, { x: 0.8, y: 4.35, w: 8.6, h: 1.25, fill: { color: ORANGE }, line: { color: ORANGE }, rectRadius: 0.12 });
  T(s, 'የሥርዓቱ ሞጁሎች ዝርዝር መግለጫ', { x: 1.05, y: 4.45, w: 8.2, h: 0.6, color: WHITE, fontFace: HF, bold: true, fontSize: 28, valign: 'middle' });
  T(s, `የእያንዳንዱ ሞጁል ምንነት፣ ይዘት፣ አሠራርና ፋይዳ · ${total} ሞጁሎች`, { x: 1.05, y: 5.05, w: 8.2, h: 0.45, color: WHITE, fontSize: 16 });
  s.addNotes(`ይህ ገለጻ የአገልጋይን፣ ማለትም የተቀናጀ የሠራተኛ አስተዳደርና አገልግሎት ሥርዓትን ${total} ሞጁሎች በዝርዝር ያስተዋውቃል። ለእያንዳንዱ ሞጁል ምንነቱን፣ ተጠቃሚዎቹን፣ የሚያስገኘውን ፋይዳ፣ ዋና ዋና ክፍሎቹን፣ የአሠራር ሂደቱንና ተፈጻሚ የሚሆኑበትን የአሠራር መርሆዎች እንመለከታለን።`);
}
// agenda
{
  const s = add('CONTENT');
  header(s, 'የገለጻው ይዘት', `${groups.length} ክፍሎች፣ ${total} ሞጁሎች`);
  const w = 5.9;
  groups.forEach((g, k) => {
    const x = 0.6 + (k % 2) * (w + 0.3), y = 1.75 + Math.floor(k / 2) * 1.3;
    s.addShape(pres.shapes.ROUNDED_RECTANGLE, { x, y, w, h: 1.1, fill: { color: TINT }, line: { color: TINT }, rectRadius: 0.1 });
    circle(s, x + 0.2, y + 0.25, 0.6, k % 2 ? BLUE : ORANGE, String(k + 1), 18);
    T(s, g.name, { x: x + 1.0, y: y + 0.13, w: w - 1.2, h: 0.42, fontFace: HF, bold: true, color: BLUE, fontSize: 15 });
    T(s, 'ሞጁሎች ' + g.mods.map(m => m.num).join('፣ '), { x: x + 1.0, y: y + 0.58, w: w - 1.2, h: 0.4, color: MUTED, fontSize: 13 });
  });
  s.addNotes(`ገለጻው በ${groups.length} ክፍሎች ተከፍሏል። ` + groups.map((g, k) => `${ORD[k]}ው ክፍል «${g.name}» ሲሆን ${g.mods.map(m => `«${m.title}»`).join('፣ ')} ${g.mods.length > 1 ? 'የሚሉትን ሞጁሎች' : 'የሚለውን ሞጁል'} ይዟል።`).join(' '));
}
// groups
groups.forEach((g, gi) => {
  section = g.name;
  pres.addSection({ title: section });
  const s = add('DARK');
  T(s, `ክፍል ${gi + 1}`, { x: 0.8, y: 1.2, w: 6, h: 0.5, color: ORANGE, fontFace: HF, bold: true, fontSize: 20 });
  T(s, g.name, { x: 0.8, y: 1.75, w: 11.5, h: 1.1, color: WHITE, fontFace: HF, bold: true, fontSize: 40 });
  const mk = arr => arr.map((m, i) => ({ text: `${m.num} · ${m.title}`, options: { bullet: { code: '25A0' }, breakLine: i < arr.length - 1, paraSpaceAfter: 6 } }));
  if (g.mods.length > 6) {
    const half = Math.ceil(g.mods.length / 2);
    T(s, mk(g.mods.slice(0, half)), { x: 0.8, y: 3.2, w: 5.8, h: 3.6, color: 'E6EDF8', fontSize: 17 });
    T(s, mk(g.mods.slice(half)), { x: 6.8, y: 3.2, w: 5.8, h: 3.6, color: 'E6EDF8', fontSize: 17 });
  } else T(s, mk(g.mods), { x: 0.8, y: 3.2, w: 11.5, h: 3.6, color: 'E6EDF8', fontSize: 18 });
  s.addNotes(`${ORD[gi]}ው ክፍል «${g.name}» ነው። በዚህ ክፍል ${g.mods.map(m => `«${m.title}»`).join('፣ ')} ${g.mods.length > 1 ? 'የሚሉትን ሞጁሎች' : 'የሚለውን ሞጁል'} እንመለከታለን።`);
  for (const m of g.mods) { opener(m); partsSlides(m); doesSlide(m); }
});
// closing
section = 'ማጠቃለያ';
pres.addSection({ title: section });
{
  const s = add('DARK');
  T(s, 'እናመሰግናለን!', { x: 0.8, y: 1.6, w: 11.7, h: 1.2, color: WHITE, fontFace: HF, bold: true, fontSize: 54 });
  T(s, `አገልጋይ ${total} ሞጁሎችን በአንድ ሥርዓት ያቀናጃል፦ ከሠራተኛው መዝገብ እስከ አገልግሎት አሰጣጥ፣ ከቅሬታና ዲሲፕሊን እስከ ሪፖርትና የአመራር ክትትል። ሁሉም ሞጁሎች አንድ የሠራተኛ መዝገብ፣ አንድ የተቋም መዋቅርና አንድ የፈቃድ ሥርዓት ይጋራሉ።`, { x: 0.8, y: 3.1, w: 11.2, h: 1.6, color: 'E6EDF8', fontSize: 20 });
  T(s, 'የተቀናጀ የሠራተኛ አስተዳደርና አገልግሎት ሥርዓት (አገልጋይ) · የአዲስ አበባ ከተማ አስተዳደር ፐብሊክ ሰርቪስና የሰው ሀብት ልማት ቢሮ', { x: 0.8, y: 6.3, w: 11.7, h: 0.5, color: 'C9D7EE', fontSize: 13 });
  s.addNotes(`በዚህ ገለጻ የአገልጋይን ${total} ሞጁሎች፣ የእያንዳንዳቸውን ምንነት፣ ይዘት፣ አሠራርና ፋይዳ ተመልክተናል። ሁሉም ሞጁሎች አንድ የሠራተኛ መዝገብ፣ አንድ የተቋም መዋቅርና አንድ የፈቃድ ሥርዓት ስለሚጋሩ፣ በአንዱ ሞጁል የተመዘገበ መረጃ በሌላው ሞጁል በራሱ ይታያል። ስለተከታተላችሁ እናመሰግናለን።`);
}
pres.writeFile({ fileName: OUT }).then(f => console.log('wrote', f, pres.slides.length, 'slides'));
