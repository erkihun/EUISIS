import LocalizedDateDisplay from '@/Components/Calendar/LocalizedDateDisplay';
import { Block, primaryBtn } from '@/Components/employees/portal/ui';

export type NationalIdentityInfo = {
    enabled: boolean;
    verified_at: string | null;
    method: string | null;
};

/**
 * My Profile: whether this person's identity was confirmed with Fayda, and the
 * button to do it (ADR 0058). Hidden while the Fayda connection is off and
 * nothing has been confirmed, so the pilot sees no dead button.
 */
export default function NationalIdentityBlock({ identity, l }: { identity: NationalIdentityInfo; l: (path: string, params?: Record<string, string>) => string }) {
    if (!identity.enabled && !identity.verified_at) {
        return null;
    }

    const verified = identity.verified_at !== null;

    return (
        <div id="national-identity">
            <Block
                title={l('fayda.title')}
                description={l('fayda.description')}
                actions={identity.enabled && !verified ? (
                    // A full page load: the person leaves for Fayda and comes back.
                    <a href={route('identity.fayda.start')} className={primaryBtn}>{l('fayda.start')}</a>
                ) : undefined}
            >
                <div className="px-5 py-4 text-sm sm:px-6">
                    {verified ? (
                        <div className="space-y-1">
                            <p className="font-medium text-(--app-foreground)">{l('fayda.verified')}</p>
                            <p className="text-(--app-muted-foreground)">
                                {l(`fayda.method_${identity.method ?? 'fayda'}`)}
                                {' · '}
                                <LocalizedDateDisplay value={identity.verified_at} />
                            </p>
                        </div>
                    ) : (
                        <p className="text-(--app-muted-foreground)">{l('fayda.not_verified')}</p>
                    )}
                </div>
            </Block>
        </div>
    );
}
