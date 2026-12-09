import { PencilIcon, Plus } from '@/Components/Icons';
import PageHeader from '@/Components/PageHeader';
import { AppActionMenu, Table, TableCard, TableTools, TBody, Td, Th, THead, Tr, badgeClassName, cx } from '@/Components/ui';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import {
    ActionErrors, Field, Popup, cardCls, inputCls, mutedCls, primaryBtn, secondaryBtn, sectionTitleCls, useKnowledge, type Category,
} from '@/modules/knowledge-sharing/lib';
import { Head, useForm } from '@inertiajs/react';
import { useState, type FormEvent, type JSX } from 'react';

interface Props {
    knowledgeSettings: { review_days: number };
    knowledgeCategories: Category[];
}

const CATEGORY_FIELDS = ['name_am', 'name_en', 'sort_order', 'is_active'];

/** Knowledge sharing > Settings: the time limit for review and the categories. */
export default function Settings({ knowledgeSettings, knowledgeCategories }: Props): JSX.Element {
    const { kt } = useKnowledge();
    const reviewForm = useForm({ review_days: String(knowledgeSettings.review_days) });
    // null: closed; 'new': adding; a category: changing it.
    const [editing, setEditing] = useState<Category | 'new' | null>(null);
    const categoryForm = useForm({ name_am: '', name_en: '', sort_order: '', is_active: true });

    const open = (category: Category | 'new') => {
        categoryForm.clearErrors();
        categoryForm.setData(category === 'new'
            ? { name_am: '', name_en: '', sort_order: String((knowledgeCategories.length + 1) * 10), is_active: true }
            : { name_am: category.name_am ?? '', name_en: category.name_en ?? '', sort_order: String(category.sort_order), is_active: category.is_active });
        setEditing(category);
    };
    const saveReview = (event: FormEvent) => {
        event.preventDefault();
        reviewForm.put(route('knowledge-sharing.settings.update'), { preserveScroll: true });
    };
    const saveCategory = (event: FormEvent) => {
        event.preventDefault();
        const options = { preserveScroll: true, onSuccess: () => setEditing(null) };
        if (editing === 'new') categoryForm.post(route('knowledge-sharing.settings.categories.store'), options);
        else if (editing) categoryForm.put(route('knowledge-sharing.settings.categories.update', editing.id), options);
    };

    return (
        <AuthenticatedLayout header={<PageHeader title={kt('settings.title')} description={kt('settings.description')} />}>
            <Head title={kt('settings.title')} />
            <div className="space-y-4 pb-4">
                <ActionErrors except={['review_days', ...CATEGORY_FIELDS]} />

                <form onSubmit={saveReview} className={cx(cardCls, 'space-y-4')} noValidate>
                    <h2 className={sectionTitleCls}>{kt('settings.reviewTitle')}</h2>
                    <Field label={kt('settings.reviewDays')} htmlFor="ks-review-days" error={reviewForm.errors.review_days} help={kt('settings.reviewDaysHelp')} required className="max-w-md">
                        <input id="ks-review-days" type="number" min={1} max={60} className={inputCls} value={reviewForm.data.review_days} onChange={(e) => reviewForm.setData('review_days', e.target.value)} />
                    </Field>
                    <div className="flex justify-end">
                        <button type="submit" className={primaryBtn} disabled={reviewForm.processing}>{kt('common.save')}</button>
                    </div>
                </form>

                <TableCard>
                    <div className="flex flex-wrap items-center justify-between gap-3 border-b border-(--app-border) px-4 py-3">
                        <div>
                            <h2 className="text-sm font-semibold text-(--app-foreground)">{kt('settings.categoriesTitle')}</h2>
                            <p className={cx(mutedCls, 'mt-0.5 text-xs')}>{kt('settings.categoriesDescription')}</p>
                        </div>
                        <button type="button" className={cx(primaryBtn, 'gap-2')} onClick={() => open('new')}>
                            <Plus className="h-4 w-4" aria-hidden />{kt('settings.addCategory')}
                        </button>
                    </div>
                    <TableTools id="knowledge-sharing-categories"><Table>
                        <THead>
                            <Tr>
                                <Th>{kt('settings.order')}</Th><Th>{kt('settings.nameAm')}</Th><Th>{kt('settings.nameEn')}</Th>
                                <Th>{kt('fields.status')}</Th><Th className="text-end">{kt('common.actions')}</Th>
                            </Tr>
                        </THead>
                        <TBody>
                            {knowledgeCategories.map((category) => (
                                <Tr key={category.id}>
                                    <Td>{category.sort_order}</Td>
                                    <Td>{category.name_am}</Td>
                                    <Td>{category.name_en}</Td>
                                    <Td><span className={badgeClassName(category.is_active ? 'success' : 'neutral')}>{kt(category.is_active ? 'settings.inUse' : 'settings.off')}</span></Td>
                                    <Td className="whitespace-nowrap text-end">
                                        <div className="flex justify-end">
                                            <AppActionMenu items={[{ label: kt('common.edit'), onClick: () => open(category), icon: <PencilIcon className="h-4 w-4" /> }]} />
                                        </div>
                                    </Td>
                                </Tr>
                            ))}
                        </TBody>
                    </Table></TableTools>
                </TableCard>
            </div>

            <Popup show={editing !== null} onClose={() => setEditing(null)} title={kt(editing === 'new' ? 'settings.addCategory' : 'settings.editCategory')}>
                <form onSubmit={saveCategory} className="space-y-4" noValidate>
                    <Field label={kt('settings.nameAm')} htmlFor="ks-category-am" error={categoryForm.errors.name_am} required>
                        <input id="ks-category-am" type="text" maxLength={150} className={inputCls} value={categoryForm.data.name_am} onChange={(e) => categoryForm.setData('name_am', e.target.value)} />
                    </Field>
                    <Field label={kt('settings.nameEn')} htmlFor="ks-category-en" error={categoryForm.errors.name_en} required>
                        <input id="ks-category-en" type="text" maxLength={150} className={inputCls} value={categoryForm.data.name_en} onChange={(e) => categoryForm.setData('name_en', e.target.value)} />
                    </Field>
                    <Field label={kt('settings.order')} htmlFor="ks-category-order" error={categoryForm.errors.sort_order}>
                        <input id="ks-category-order" type="number" min={0} max={9999} className={inputCls} value={categoryForm.data.sort_order} onChange={(e) => categoryForm.setData('sort_order', e.target.value)} />
                    </Field>
                    <label className="inline-flex items-center gap-2 text-sm text-(--app-foreground)">
                        <input type="checkbox" checked={categoryForm.data.is_active} onChange={(e) => categoryForm.setData('is_active', e.target.checked)} />
                        {kt('settings.active')}
                    </label>
                    <div className="flex flex-wrap justify-end gap-3">
                        <button type="button" className={secondaryBtn} onClick={() => setEditing(null)}>{kt('common.cancel')}</button>
                        <button type="submit" className={primaryBtn} disabled={categoryForm.processing}>{kt('common.save')}</button>
                    </div>
                </form>
            </Popup>
        </AuthenticatedLayout>
    );
}
