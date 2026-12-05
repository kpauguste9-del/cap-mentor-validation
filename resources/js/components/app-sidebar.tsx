import { isRtl } from '@/lib/i18n';
import { t } from '@/lib/i18n';
import { Link, usePage } from '@inertiajs/react';
import {
    BookOpen,
    LayoutGrid,
    NotebookPen,
    MessagesSquare,
    AudioLines,
    MessageCircleHeart,
    UsersRound,
    Library,
} from 'lucide-react';
import AppLogo from '@/components/app-logo';
import { NavMain } from '@/components/nav-main';
import { NavUser } from '@/components/nav-user';
import {
    Sidebar,
    SidebarContent,
    SidebarFooter,
    SidebarHeader,
    SidebarMenu,
    SidebarMenuButton,
    SidebarMenuItem,
} from '@/components/ui/sidebar';
import { dashboard } from '@/routes';
import type { Auth, NavItem } from '@/types';

const mainNavItems: NavItem[] = [
    { title: t('Vue d’ensemble'), href: dashboard(), icon: LayoutGrid },
    { title: t('Mon mentor'), href: '/mentor', icon: MessagesSquare },
    { title: t('Coach réflexif'), href: '/coach', icon: MessageCircleHeart },
    { title: t('Ma formation'), href: '/formation', icon: BookOpen },
    {
        title: t('Diagnostic pédagogique'),
        href: '/diagnostic',
        icon: MessagesSquare,
    },
    { title: t('Simulations'), href: '/simulation', icon: AudioLines },
    { title: t('Bibliothèque'), href: '/bibliotheque', icon: Library },
    { title: t('Atelier LaTeX'), href: '/atelier', icon: NotebookPen },
];

const guidanceItem: NavItem = {
    title: t('Accompagnement'),
    href: '/accompagnement',
    icon: UsersRound,
};

export function AppSidebar() {
    const { auth } = usePage<{ auth: Auth }>().props;
    const items = auth.canGuideTeachers
        ? [...mainNavItems, guidanceItem]
        : [...mainNavItems];

    if (auth.canImportFeedbacks) items.push({ title: t('Administration'), href: '/admin/feedbacks', icon: UsersRound });

    return (
        <Sidebar
            side={isRtl() ? 'right' : 'left'}
            collapsible="icon"
            variant="sidebar"
        >
            <SidebarHeader>
                <SidebarMenu>
                    <SidebarMenuItem>
                        <SidebarMenuButton size="lg" asChild>
                            <Link href={dashboard()} prefetch>
                                <AppLogo />
                            </Link>
                        </SidebarMenuButton>
                    </SidebarMenuItem>
                </SidebarMenu>
            </SidebarHeader>

            <SidebarContent>
                <NavMain items={items.slice(0, 2)} label={t('Mon espace')} />
                <NavMain
                    items={items.slice(2)}
                    label={t('Atelier pédagogique')}
                />
            </SidebarContent>

            <SidebarFooter>
                <p className="px-3 pb-3 text-xs text-sidebar-foreground/65 group-data-[collapsible=icon]:hidden">
                    {t('Un espace')}{' '}
                    <span className="font-bold text-sidebar-foreground">
                        {t('Cap Mission')}
                    </span>
                </p>
                <NavUser />
            </SidebarFooter>
        </Sidebar>
    );
}
