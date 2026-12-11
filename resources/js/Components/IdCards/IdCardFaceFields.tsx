import type { CSSProperties } from 'react';
import {
    layoutBox, layoutStyle, printedFieldElements, roleStyle, useIdCardTemplate,
    type AnyLayoutElement, type LayoutSide,
} from '@/Components/IdCards/IdCardTemplateContext';
import IdCardBilingualField, { buildCardFields, printedDepth, type FieldSource } from '@/Components/IdCards/IdCardBilingualField';

/** How close to the bottom edge a field's last line may print. Mirrors IdCardSvgRenderer::CARD_EDGE. */
const CARD_EDGE = 16;

type Props = {
    side: LayoutSide;
    orientation: 'landscape' | 'portrait';
    /** Every field value the card has; this face shows the ones placed on it. */
    source: FieldSource;
    labelStyle: CSSProperties;
    valueStyle: CSSProperties;
};

/**
 * The printed fields on one face, each in its own `field_<key>` box. A field
 * prints on the face the template put it (layout_config.faces), so the same
 * component draws the front's identity rows or an emergency contact moved
 * there, and the reverse on the back. IdCardSvgRenderer::rowsOn mirrors it.
 *
 * A portrait card's name and ID number are its own badge elements, drawn by
 * the portrait front, so they are left out here.
 */
export default function IdCardFaceFields({ side, orientation, source, labelStyle, valueStyle }: Props) {
    const cardTemplate = useIdCardTemplate(orientation);
    const rows = new Map(buildCardFields(source).map((row) => [row.key, row]));
    // Sizes in the template's px, defaulting as IdCardTextStyle::ROLES does.
    const labelRole = roleStyle(cardTemplate, side, 'label');
    const valueRole = roleStyle(cardTemplate, side, 'value');
    const labelPx = Number.parseFloat(labelRole?.font_size ?? '') || 7;
    const valuePx = Number.parseFloat(valueRole?.font_size ?? '') || (side === 'back' ? 8 : 10);
    // Bold text prints wider; the printed card measures it so (IdCardSvgRenderer::textWidth).
    const labelBold = Number.parseInt(labelRole?.font_weight ?? '400', 10) >= 600;
    const valueBold = Number.parseInt(valueRole?.font_weight ?? '600', 10) >= 600;
    // Landscape cards are drawn on an 856×540 canvas, portrait on 540×856.
    const canvasWidth = orientation === 'portrait' ? 540 : 856;
    const canvasHeight = orientation === 'portrait' ? 856 : 540;
    // The label's baseline sits one line below the box's top edge, as printed.
    const firstLine = Math.max(16, Math.ceil(labelPx * 2));

    return (
        <>
            {printedFieldElements(cardTemplate?.employee_fields, side, orientation, cardTemplate?.layout_config?.faces)
                .filter(({ element }) => element.startsWith('field_'))
                .map(({ key, element }) => {
                    const row = rows.get(key);
                    // A field with no value in either language prints nothing, as on the
                    // server (IdCardSvgRenderer::rowsOn): never a label beside a dash.
                    if (!row || (!row.valueAm && !row.valueEn)) return null;
                    const { key: fieldKey, ...field } = row;
                    const box = layoutBox(cardTemplate, element as AnyLayoutElement, side);
                    const fit = { widthPct: box.w, labelPx, valuePx, canvasWidth, labelBold, valueBold };
                    // A box too close to the bottom edge is raised until the field's last
                    // line is on the card, as IdCardSvgRenderer::bilingualField does.
                    const lowest = canvasHeight - CARD_EDGE - printedDepth(field, fieldKey, fit) - firstLine;
                    const style = layoutStyle(cardTemplate, element as AnyLayoutElement, side);
                    if ((box.y / 100) * canvasHeight > lowest) style.top = `${(Math.max(0, lowest) / canvasHeight) * 100}%`;
                    return (
                        <div key={key} data-card-field={key} className="min-w-0" style={style}>
                            <IdCardBilingualField
                                {...field}
                                fieldKey={fieldKey}
                                labelStyle={labelStyle}
                                valueStyle={valueStyle}
                                fit={fit}
                            />
                        </div>
                    );
                })}
        </>
    );
}
