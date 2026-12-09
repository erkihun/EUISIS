import Modal from '@/Components/Modal';
import { Block, linkBtn, primaryBtn } from '@/Components/employees/portal/ui';
import type { SelfServiceDigitalCard } from '@/Components/employees/portal/types';
import { useState, type JSX } from 'react';

type Translate = (key: string) => string;

/**
 * The employee's own card on their screen: the printed faces, turned over
 * with one button, and the card's QR enlarged for a checker to scan.
 */
export default function DigitalIdCard({ card, l }: { card: SelfServiceDigitalCard; l: Translate }): JSX.Element {
    const [side, setSide] = useState<'front' | 'back'>('front');
    const [qrOpen, setQrOpen] = useState(false);
    const portrait = card.orientation === 'portrait';

    return (
        <Block title={l('digital_card')}>
            <div className="flex flex-col items-center gap-4">
                <img
                    src={side === 'front' ? card.front_image : card.back_image}
                    alt={`${l('digital_card')} – ${l(side)}`}
                    className={`w-full rounded-xl border border-(--app-border) bg-white shadow-md ${portrait ? 'max-w-xs' : 'max-w-md'}`}
                />
                <div className="flex flex-wrap items-center justify-center gap-3">
                    <button type="button" className={primaryBtn} onClick={() => setQrOpen(true)}>
                        {l('show_qr')}
                    </button>
                    <button type="button" className={linkBtn} aria-pressed={side === 'back'} onClick={() => setSide(side === 'front' ? 'back' : 'front')}>
                        {side === 'front' ? l('show_back') : l('show_front')}
                    </button>
                </div>
                <p className="text-center text-xs text-gray-500 dark:text-slate-400">{l('digital_card_hint')}</p>
            </div>

            <Modal show={qrOpen} maxWidth="sm" onClose={() => setQrOpen(false)}>
                <div className="flex flex-col items-center gap-3 bg-white p-6 text-center">
                    <img src={card.qr_image} alt={l('show_qr')} className="aspect-square w-full max-w-[320px]" />
                    <p className="font-mono text-sm text-gray-900">{card.card_number}</p>
                    <p className="text-sm text-gray-600">{l('qr_hint')}</p>
                    <button type="button" className={primaryBtn} onClick={() => setQrOpen(false)}>
                        {l('close')}
                    </button>
                </div>
            </Modal>
        </Block>
    );
}
