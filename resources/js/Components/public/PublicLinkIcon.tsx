import type { ComponentType, SVGProps } from 'react';
import {
    BadgeCheckIcon,
    ChevronRight,
    ExternalLinkIcon,
    HomeIcon,
    Layers,
    LifeBuoyIcon,
    MegaphoneIcon,
    QrCodeIcon,
} from '@/Components/Icons';
import type { PublicLink } from './PublicHeader';

type Icon = ComponentType<SVGProps<SVGSVGElement>>;

/**
 * One icon per public route a link may target (the list in PublicUrlPolicy).
 * Links are managed in Public Site Management, so the icon follows the
 * destination, never the label an administrator typed.
 */
const ROUTE_ICONS: Record<string, Icon> = {
    home: HomeIcon,
    'public.announcements': MegaphoneIcon,
    'public.verify': BadgeCheckIcon,
    'public.services': Layers,
    'public.support': LifeBuoyIcon,
    'id-checker.index': QrCodeIcon,
};

export default function PublicLinkIcon({ link, className = 'h-4 w-4 shrink-0' }: { link: PublicLink; className?: string }) {
    const Icon = link.external
        ? ExternalLinkIcon
        : (link.route_name ? ROUTE_ICONS[link.route_name] : undefined) ?? ChevronRight;

    return <Icon className={className} aria-hidden="true" />;
}
