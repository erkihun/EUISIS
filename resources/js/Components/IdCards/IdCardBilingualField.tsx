import type { CSSProperties } from 'react';
import enDict from '@/i18n/en';
import amDict from '@/i18n/am';
import enEmployees from '@/i18n/en/employees';
import amEmployees from '@/i18n/am/employees';

/**
 * Fields whose two language labels print on one line, above a single value:
 * the value reads the same in either language, so a second row would only
 * repeat it.
 * Mirrored in IdCardSvgRenderer::JOINED_LABEL_FIELDS.
 */
const JOINED_LABEL_FIELDS = ['idNumber', 'emergency_contact_name', 'emergency_contact_phone'];

/**
 * How wide `text` prints at `size`, in canvas units: averages measured from
 * the bundled fonts (Inter for Latin, Abyssinica SIL for Ethiopic), a little
 * on the wide side so a column reserved from it is never too narrow.
 * Mirrors IdCardSvgRenderer::textWidth, bucket for bucket.
 */
export function textWidth(text: string, size: number, bold = false): number {
    let em = 0;
    for (const char of text) {
        const code = char.codePointAt(0) ?? 0;
        if ((code >= 0x1200 && code <= 0x139f) || (code >= 0x2d80 && code <= 0x2ddf)) em += 0.68;
        else if (char === ' ') em += 0.29;
        else if ('ijlI'.includes(char)) em += 0.26;
        else if (".,:;'|!".includes(char)) em += 0.3;
        else if ('frt/()'.includes(char)) em += 0.36;
        else if ('-_'.includes(char)) em += 0.46;
        else if ('mw'.includes(char)) em += 0.85;
        else if ('MW@'.includes(char)) em += 0.95;
        else if (char >= 'A' && char <= 'Z') em += 0.68;
        else if (char >= '0' && char <= '9') em += 0.6;
        else em += 0.58;
    }
    return em * size * (bold ? 1.06 : 1);
}

/**
 * Fields that always print their value on the line below the label, however
 * much room the column has.
 * Mirrored in IdCardSvgRenderer::STACKED_VALUE_FIELDS.
 */
const STACKED_VALUE_FIELDS = ['idNumber'];

type Props = {
    labelAm: string;
    valueAm?: string | null;
    labelEn: string;
    valueEn?: string | null;
    /** Identifies the field; decides whether the two labels share a line. */
    fieldKey?: string;
    /** Template typography for the label row. */
    labelStyle: CSSProperties;
    /** Template typography for the value; the name field passes its own style. */
    valueStyle: CSSProperties;
    /**
     * The field's own layout box: its width in percent of the card and the
     * template's label/value sizes in px. Given this, the field takes the
     * printed card's shape (IdCardSvgRenderer::bilingualField), so a box sized
     * on screen holds the same number of lines in print.
     */
    fit?: { widthPct: number; labelPx: number; valuePx: number; canvasWidth?: number; labelBold?: boolean; valueBold?: boolean };
};

/** The SVG canvas width and font scale the printed card is drawn at. */
const CANVAS_WIDTH = 856;
const CANVAS_SCALE = 2;

type FitBox = NonNullable<Props['fit']>;

/**
 * How far below a field's first baseline its last line prints, in canvas
 * units, by the printed card's rule (IdCardSvgRenderer::bilingualField): used
 * to raise a field whose box sits too close to the bottom edge.
 */
export function printedDepth(
    field: { labelAm: string; valueAm?: string | null; labelEn: string; valueEn?: string | null },
    fieldKey: string,
    fit: FitBox,
): number {
    const am = field.valueAm || field.valueEn || '';
    const joins = JOINED_LABEL_FIELDS.includes(fieldKey);
    const labels = joins ? [`${field.labelAm} / ${field.labelEn}`] : [field.labelAm, field.labelEn];
    const width = (fit.widthPct / 100) * (fit.canvasWidth ?? CANVAS_WIDTH);
    const labelSize = fit.labelPx * CANVAS_SCALE;
    const valueSize = fit.valuePx * CANVAS_SCALE;
    const widest = Math.max(...labels.map((label) => textWidth(label, labelSize, fit.labelBold)));
    const labelWidth = Math.ceil(widest + Math.max(6, labelSize * 0.4));
    const stacked = STACKED_VALUE_FIELDS.includes(fieldKey) || (joins
        ? labelWidth + textWidth(am, valueSize, fit.valueBold) > width
        : labelWidth > width * 0.55);
    const labelLines = joins && widest > width && labels[0].includes(' / ') ? 2 : 1;
    const lineGap = Math.trunc(Math.max(labelSize + 2, 12));
    const rowGap = stacked ? Math.trunc(Math.max(valueSize + lineGap + 4, 30)) : Math.trunc(Math.max(valueSize + 4, 18));

    return (labels.length - 1) * rowGap + (stacked ? lineGap * labelLines : 0);
}

/**
 * One front-face field as two stacked rows — the Amharic label and value, then
 * the English label and value beneath. Labels share a fixed column so values
 * line up, and neither row is ever collapsed into "amharic | english".
 */
export default function IdCardBilingualField({
    labelAm,
    valueAm,
    labelEn,
    valueEn,
    fieldKey,
    labelStyle,
    valueStyle,
    fit,
}: Props) {
    // A missing translation prints the other language's value; a field with no
    // value at all is left off the card (IdCardSvgRenderer::rowsOn), never
    // printed as a label beside a dash.
    const am = valueAm || valueEn;
    const en = valueEn || valueAm;
    if (!am && !en) return null;

    // The ID label is an abbreviation of a value that reads the same in either
    // language, so the two labels share one line rather than printing an
    // identical value twice. Keyed, not inferred from the values, so a name
    // that happens to match in both languages still gets two rows.
    const joins = fieldKey !== undefined && JOINED_LABEL_FIELDS.includes(fieldKey);
    const rows: ReadonlyArray<readonly [string, string | null | undefined]> = joins
        ? [[`${labelAm} / ${labelEn}`, am]]
        : [
              [labelAm, am],
              [labelEn, en],
          ];

    // Label and value share a two-track grid so every value in a column starts
    // at the same x. Without a reserved label track the rows drift apart and
    // long labels push their value off the card.
    //
    // A long label cannot sit beside its value in a narrow column without
    // squeezing the value to nothing, so those wrap onto their own line.
    // A joined label is longer than either half, so it stacks on narrow cards.
    // The ID number stacks unconditionally, so the emphasised band reads as a
    // label with the number beneath it.
    const longest = Math.max(...rows.map(([label]) => label.length));
    const alwaysStacked = fieldKey !== undefined && STACKED_VALUE_FIELDS.includes(fieldKey);
    let stacked = longest > 12 || alwaysStacked;
    let labelLines: string[] | null = null;
    if (fit) {
        // The printed card's rule, in its own canvas units
        // (IdCardSvgRenderer::bilingualField): the label column is as wide as
        // the widest label really prints plus a gap, and a label sits beside
        // its value when that column takes at most 55% of the box (a joined
        // label, when the value still fits after it).
        const width = (fit.widthPct / 100) * (fit.canvasWidth ?? CANVAS_WIDTH);
        const labelSize = fit.labelPx * CANVAS_SCALE;
        const valueSize = fit.valuePx * CANVAS_SCALE;
        const widest = Math.max(...rows.map(([label]) => textWidth(label, labelSize, fit.labelBold)));
        const labelWidth = Math.ceil(widest + Math.max(6, labelSize * 0.4));
        // A shared label wider than its box breaks after the " / ", as it prints.
        const shared = rows[0][0];
        if (joins && widest > width && shared.includes(' / ')) {
            const at = shared.indexOf(' / ');
            labelLines = [`${shared.slice(0, at)} /`, shared.slice(at + 3)];
        }
        stacked = alwaysStacked || (joins
            ? labelWidth + textWidth(am ?? '', valueSize, fit.valueBold) > width
            : labelWidth > width * 0.55);
    }
    const rowClass = stacked
        ? 'leading-tight'
        : 'grid grid-cols-[minmax(0,auto)_minmax(0,1fr)] items-baseline gap-x-1 leading-tight';
    const labelClass = 'block min-w-0 wrap-break-word';
    const valueClass = 'block min-w-0 wrap-break-word font-semibold';

    return (
        <div className="min-w-0">
            {rows.map(([label, value], row) => (
                <div key={row} className={`${rowClass} min-w-0`}>
                    <span className={labelClass} style={labelStyle}>
                        {labelLines
                            ? labelLines.map((line, index) => <span key={index} className="block whitespace-nowrap">{line}</span>)
                            : label}
                    </span>
                    <span className={valueClass} style={valueStyle}>{value}</span>
                </div>
            ))}
        </div>
    );
}

export type FieldSource = {
    fullName?: string | null;
    fullNameAm?: string | null;
    gender?: string | null;
    dateOfBirth?: string | null;
    dateOfBirthAm?: string | null;
    nationality?: string | null;
    nationalityAm?: string | null;
    employmentStatus?: string | null;
    /** The date the card is valid until: Gregorian for the English row, Ethiopian for the Amharic. */
    validUntil?: string | null;
    validUntilAm?: string | null;
    cardNumber: string;
    /** Shown as the ID Number on the card face. */
    employeeNumber?: string | null;
    emergencyContactName?: string | null;
    emergencyContactPhone?: string | null;
};

/** A label/value pair resolved in both languages. */
export type BilingualField = {
    key: string;
    labelAm: string;
    valueAm?: string | null;
    labelEn: string;
    valueEn?: string | null;
};

// Only employment types belong here. Lifecycle values such as "active" must
// never be substituted when an older employee record has no employment type.
const statusOf = (employees: Record<string, unknown>, status?: string | null) =>
    status ? (employees[`employmentType_${status}`] as string | undefined) ?? null : null;

/**
 * Every field a card can print, on either face: the identity rows and the
 * emergency contact. A face picks the ones placed on it. The holder's own
 * phone, email and address are not card fields (ADR 0074).
 */
export function buildCardFields(source: FieldSource): BilingualField[] {
    const same = (key: string, labelAm: string, labelEn: string, value?: string | null): BilingualField =>
        ({ key, labelAm, labelEn, valueAm: value, valueEn: value });

    return [
        ...buildBilingualFields(source),
        same('emergency_contact_name', amDict.idCards.emergencyContactNameLabel, enDict.idCards.emergencyContactNameLabel, source.emergencyContactName),
        same('emergency_contact_phone', amDict.idCards.emergencyContactPhoneLabel, enDict.idCards.emergencyContactPhoneLabel, source.emergencyContactPhone),
    ];
}

/**
 * The seven front-face fields, each resolved in both languages. A missing
 * translation falls back to the other language so a row never renders blank.
 */
export function buildBilingualFields(source: FieldSource): BilingualField[] {
    const { gender } = source;
    const genderAm = gender === 'male' ? amDict.idCards.maleLabel : gender === 'female' ? amDict.idCards.femaleLabel : gender;
    const genderEn = gender === 'male' ? enDict.idCards.maleLabel : gender === 'female' ? enDict.idCards.femaleLabel : gender;

    return [
        {
            key: 'name',
            labelAm: amDict.idCards.nameLabel, valueAm: source.fullNameAm ?? source.fullName,
            labelEn: enDict.idCards.nameLabel, valueEn: source.fullName ?? source.fullNameAm,
        },
        {
            key: 'sex',
            labelAm: amDict.idCards.sexLabel, valueAm: genderAm,
            labelEn: enDict.idCards.sexLabel, valueEn: genderEn,
        },
        {
            key: 'dob',
            labelAm: amDict.idCards.dobLabel, valueAm: source.dateOfBirthAm ?? source.dateOfBirth,
            labelEn: enDict.idCards.dobLabel, valueEn: source.dateOfBirth ?? source.dateOfBirthAm,
        },
        {
            key: 'nationality',
            labelAm: amDict.idCards.nationalityLabel, valueAm: source.nationalityAm ?? (source.nationality?.toLowerCase() === 'ethiopian' ? amDict.idCards.ethiopianNationality : source.nationality),
            labelEn: enDict.idCards.nationalityLabel, valueEn: source.nationality?.toLowerCase() === 'ethiopian' ? enDict.idCards.ethiopianNationality : source.nationality ?? source.nationalityAm,
        },
        {
            key: 'employment',
            labelAm: amDict.idCards.employmentStatusLabel, valueAm: statusOf(amEmployees, source.employmentStatus),
            labelEn: enDict.idCards.employmentStatusLabel, valueEn: statusOf(enEmployees, source.employmentStatus),
        },
        {
            key: 'expiry',
            labelAm: amDict.idCards.validUntilLabel, valueAm: source.validUntilAm ?? source.validUntil,
            labelEn: enDict.idCards.validUntilLabel, valueEn: source.validUntil ?? source.validUntilAm,
        },
        {
            key: 'idNumber',
            labelAm: amDict.idCards.idNumberLabel, valueAm: source.employeeNumber,
            labelEn: enDict.idCards.idNumberLabel, valueEn: source.employeeNumber,
        },
    ];
}
