import LocalizedDateDisplay from "@/Components/Calendar/LocalizedDateDisplay";
import LocalizedDatePicker from "@/Components/Calendar/LocalizedDatePicker";
import PageHeader from "@/Components/PageHeader";
import { buttonClassName, cx, inputClassName } from "@/Components/ui";
import { useLocale } from "@/hooks/useLocale";
import AuthenticatedLayout from "@/Layouts/AuthenticatedLayout";
import { localizedName } from "@/utils/localizedName";
import { Head, Link, router, useForm } from "@inertiajs/react";
import { FormEvent, useMemo, useState } from "react";
import type { FloatingPeriodRow } from "./Index";

type VacantPosition = {
    id: string;
    job_position_code: string | null;
    title_en: string | null;
    title_am: string | null;
    grade_level: string | null;
    unit: { id: string; name_en: string | null; name_am: string | null } | null;
    is_locked: boolean;
};

type Props = {
    period: FloatingPeriodRow;
    positions: VacantPosition[];
    organizations: {
        id: string;
        name_en: string | null;
        name_am: string | null;
    }[];
    targetOrganizationId: string;
    earliestDate: string;
    today: string;
    payEnabled: boolean;
};

/** Place a floating employee on a vacant position of their own or of another institution (ADR 0071). */
export default function FloatingEmployeesPlace({
    period,
    positions,
    organizations,
    targetOrganizationId,
    earliestDate,
    today,
    payEnabled,
}: Props) {
    const { t, locale } = useLocale();
    const form = useForm({
        position_id: "",
        effective_date: today >= earliestDate ? today : "",
        placement_reference: "",
        notes: "",
    });
    const ownOrganizationId = period.organization?.id ?? "";
    const otherInstitution = targetOrganizationId !== ownOrganizationId;
    const [unitId, setUnitId] = useState("");

    // The work units of the chosen institution that have a vacant position.
    const units = useMemo(() => {
        const byId = new Map<string, NonNullable<VacantPosition["unit"]>>();
        positions.forEach((position) => {
            if (position.unit) byId.set(position.unit.id, position.unit);
        });
        return [...byId.values()].sort((a, b) =>
            localizedName(a.name_en ?? "", a.name_am, locale).localeCompare(
                localizedName(b.name_en ?? "", b.name_am, locale),
            ),
        );
    }, [positions, locale]);
    const unitPositions =
        unitId === ""
            ? positions
            : positions.filter((position) => position.unit?.id === unitId);

    // The vacant positions belong to one institution at a time; choosing another reloads the list.
    function chooseOrganization(organizationId: string) {
        form.setData("position_id", "");
        setUnitId("");
        router.get(
            route("floating-employees.place", period.id),
            organizationId === ownOrganizationId
                ? {}
                : { organization_id: organizationId },
            {
                preserveState: true,
                preserveScroll: true,
                replace: true,
                only: ["positions", "targetOrganizationId"],
            },
        );
    }

    const labelClass = "block text-sm font-medium text-(--app-foreground)";
    const inputClass = cx(inputClassName, "mt-1 block w-full");
    const errorClass = "mt-1 block text-sm text-red-600";
    const mutedClass = "text-(--app-muted-foreground)";
    const hasLocked = unitPositions.some((position) => position.is_locked);

    function submit(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        form.post(route("floating-employees.place.store", period.id));
    }

    return (
        <AuthenticatedLayout
            contentWidth="form"
            header={
                <PageHeader
                    backHref={route("floating-employees.index")}
                    title={t("floatingEmployees.placement.title")}
                    description={t("floatingEmployees.placement.description")}
                />
            }
        >
            <Head title={t("floatingEmployees.placement.title")} />

            <form
                onSubmit={submit}
                className="space-y-6 rounded-panel border border-(--app-border) bg-(--app-surface) p-6"
            >
                <dl className="grid gap-x-6 gap-y-3 text-sm md:grid-cols-2">
                    <div>
                        <dt className={mutedClass}>
                            {t("floatingEmployees.placement.employee")}
                        </dt>
                        <dd className="font-medium text-(--app-foreground)">
                            {period.employee
                                ? localizedName(
                                      period.employee.name_en ?? "",
                                      period.employee.name_am,
                                      locale,
                                  )
                                : "—"}
                            <span
                                className={cx(
                                    "ml-2 font-mono text-xs",
                                    mutedClass,
                                )}
                            >
                                {period.employee?.employee_number}
                            </span>
                        </dd>
                    </div>
                    <div>
                        <dt className={mutedClass}>
                            {t("floatingEmployees.columns.organization")}
                        </dt>
                        <dd>
                            {period.organization
                                ? localizedName(
                                      period.organization.name_en ?? "",
                                      period.organization.name_am,
                                      locale,
                                  )
                                : "—"}
                        </dd>
                    </div>
                    <div>
                        <dt className={mutedClass}>
                            {t("floatingEmployees.placement.fromPosition")}
                        </dt>
                        <dd>
                            {period.from_position
                                ? localizedName(
                                      period.from_position.title_en ?? "",
                                      period.from_position.title_am,
                                      locale,
                                  )
                                : "—"}
                        </dd>
                    </div>
                    <div>
                        <dt className={mutedClass}>
                            {t("floatingEmployees.placement.recordedGrade")}
                        </dt>
                        <dd>
                            {period.grade ?? "—"}
                            {period.step_no !== null
                                ? ` / ${period.step_no}`
                                : ""}
                        </dd>
                    </div>
                    <div>
                        <dt className={mutedClass}>
                            {t("floatingEmployees.placement.since")}
                        </dt>
                        <dd>
                            <LocalizedDateDisplay value={period.started_on} />
                        </dd>
                    </div>
                    <div>
                        <dt className={mutedClass}>
                            {t("floatingEmployees.columns.decision")}
                        </dt>
                        <dd>{period.decision_reference ?? "—"}</dd>
                    </div>
                </dl>

                {organizations.length > 0 && (
                    <label className={labelClass}>
                        {t("floatingEmployees.placement.targetOrganization")}
                        <select
                            className={inputClass}
                            value={targetOrganizationId}
                            onChange={(event) =>
                                chooseOrganization(event.target.value)
                            }
                        >
                            {organizations.map((organization) => (
                                <option
                                    key={organization.id}
                                    value={organization.id}
                                >
                                    {localizedName(
                                        organization.name_en ?? "",
                                        organization.name_am,
                                        locale,
                                    )}
                                    {organization.id === ownOrganizationId
                                        ? ` (${t("floatingEmployees.placement.ownOrganization")})`
                                        : ""}
                                </option>
                            ))}
                        </select>
                    </label>
                )}

                {otherInstitution && (
                    <div className="rounded-lg border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-800 dark:border-amber-900/60 dark:bg-amber-950/30 dark:text-amber-300">
                        {t(
                            "floatingEmployees.placement.otherOrganizationNotice",
                        )}
                    </div>
                )}

                {positions.length === 0 ? (
                    <div className="rounded-lg border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-800 dark:border-amber-900/60 dark:bg-amber-950/30 dark:text-amber-300">
                        {t("floatingEmployees.placement.noPositions")}
                    </div>
                ) : (
                    <>
                        <label className={labelClass}>
                            {t("floatingEmployees.placement.targetUnit")}
                            <select
                                className={inputClass}
                                value={unitId}
                                onChange={(event) => {
                                    setUnitId(event.target.value);
                                    form.setData("position_id", "");
                                }}
                            >
                                <option value="">
                                    {t("floatingEmployees.placement.allUnits")}
                                </option>
                                {units.map((unit) => (
                                    <option key={unit.id} value={unit.id}>
                                        {localizedName(
                                            unit.name_en ?? "",
                                            unit.name_am,
                                            locale,
                                        )}
                                    </option>
                                ))}
                            </select>
                        </label>
                        <label className={labelClass}>
                            {t("floatingEmployees.placement.position")}
                            <select
                                className={inputClass}
                                required
                                value={form.data.position_id}
                                onChange={(event) =>
                                    form.setData(
                                        "position_id",
                                        event.target.value,
                                    )
                                }
                            >
                                <option value="">
                                    {t(
                                        "floatingEmployees.placement.selectPosition",
                                    )}
                                </option>
                                {unitPositions.map((position) => (
                                    <option
                                        key={position.id}
                                        value={position.id}
                                        disabled={position.is_locked}
                                    >
                                        {[
                                            position.job_position_code,
                                            localizedName(
                                                position.title_en ?? "",
                                                position.title_am,
                                                locale,
                                            ),
                                            position.grade_level,
                                            position.unit
                                                ? localizedName(
                                                      position.unit.name_en ??
                                                          "",
                                                      position.unit.name_am,
                                                      locale,
                                                  )
                                                : null,
                                        ]
                                            .filter(Boolean)
                                            .join(" · ")}
                                        {position.is_locked
                                            ? ` (${t("floatingEmployees.placement.locked")})`
                                            : ""}
                                    </option>
                                ))}
                            </select>
                            {hasLocked && (
                                <span
                                    className={cx(
                                        "mt-1 block text-xs",
                                        mutedClass,
                                    )}
                                >
                                    {t(
                                        "floatingEmployees.placement.lockedHint",
                                    )}
                                </span>
                            )}
                            {form.errors.position_id && (
                                <span className={errorClass}>
                                    {form.errors.position_id}
                                </span>
                            )}
                        </label>
                    </>
                )}

                <div>
                    <label className={labelClass} htmlFor="placement-date">
                        {t("floatingEmployees.placement.effectiveDate")}
                    </label>
                    <div className="mt-1">
                        <LocalizedDatePicker
                            id="placement-date"
                            value={form.data.effective_date}
                            min={earliestDate}
                            max={today}
                            required
                            onChange={(value) =>
                                form.setData("effective_date", value)
                            }
                        />
                    </div>
                    {form.errors.effective_date && (
                        <span className={errorClass}>
                            {form.errors.effective_date}
                        </span>
                    )}
                </div>

                <label className={labelClass}>
                    {t("floatingEmployees.placement.placementReference")}
                    <input
                        type="text"
                        className={inputClass}
                        maxLength={120}
                        required={otherInstitution}
                        value={form.data.placement_reference}
                        onChange={(event) =>
                            form.setData(
                                "placement_reference",
                                event.target.value,
                            )
                        }
                    />
                    {otherInstitution && (
                        <span className={cx("mt-1 block text-xs", mutedClass)}>
                            {t(
                                "floatingEmployees.placement.placementReferenceHint",
                            )}
                        </span>
                    )}
                    {form.errors.placement_reference && (
                        <span className={errorClass}>
                            {form.errors.placement_reference}
                        </span>
                    )}
                </label>

                <label className={labelClass}>
                    {t("floatingEmployees.placement.notes")}
                    <textarea
                        className={inputClass}
                        rows={3}
                        maxLength={2000}
                        value={form.data.notes}
                        onChange={(event) =>
                            form.setData("notes", event.target.value)
                        }
                    />
                    {form.errors.notes && (
                        <span className={errorClass}>{form.errors.notes}</span>
                    )}
                </label>

                {payEnabled && (
                    <div className="rounded-lg border border-(--app-border) bg-(--app-surface-muted) px-4 py-3 text-sm text-(--app-foreground)">
                        <p className="font-medium">
                            {t("floatingEmployees.placement.payRuleTitle")}
                        </p>
                        <ul className="mt-1 list-disc space-y-1 pl-5">
                            <li>
                                {t("floatingEmployees.placement.payRuleHigher")}
                            </li>
                            <li>
                                {t("floatingEmployees.placement.payRuleLower")}
                            </li>
                            <li>
                                {t(
                                    "floatingEmployees.placement.payRuleAllowances",
                                )}
                            </li>
                            {otherInstitution && (
                                <li>
                                    {t(
                                        "floatingEmployees.placement.payRuleOtherInstitution",
                                    )}
                                </li>
                            )}
                        </ul>
                    </div>
                )}

                <div className="flex justify-end gap-3">
                    <Link
                        href={route("floating-employees.index")}
                        className={buttonClassName({ variant: "outline" })}
                    >
                        {t("common.cancel")}
                    </Link>
                    <button
                        type="submit"
                        disabled={
                            form.processing ||
                            form.data.position_id === "" ||
                            form.data.effective_date === ""
                        }
                        className={buttonClassName({ variant: "primary" })}
                    >
                        {t("floatingEmployees.placement.submit")}
                    </button>
                </div>
            </form>
        </AuthenticatedLayout>
    );
}
