import { ModelControl } from '@/components/model-control';
import { t } from '@/lib/i18n';
import { LanguageSwitcher } from '@/components/language-switcher';
import { Breadcrumbs } from '@/components/breadcrumbs';
import { SessionClock } from '@/components/session-clock';
import { Moon, Sun } from 'lucide-react';
import { Button } from '@/components/ui/button';
import { useAppearance } from '@/hooks/use-appearance';
import { SidebarTrigger } from '@/components/ui/sidebar';
import type { BreadcrumbItem as BreadcrumbItemType } from '@/types';

export function AppSidebarHeader({
    breadcrumbs = [],
}: {
    breadcrumbs?: BreadcrumbItemType[];
}) {
    const { resolvedAppearance, updateAppearance } = useAppearance();
    const dark = resolvedAppearance === 'dark';
    return (
        <header className="flex h-16 shrink-0 items-center gap-2 border-b border-sidebar-border/50 px-6 transition-[width,height] ease-linear group-has-data-[collapsible=icon]/sidebar-wrapper:h-12 md:px-4">
            <div className="flex min-w-0 flex-1 items-center gap-2 overflow-hidden">
                <SidebarTrigger className="-ml-1" />
                <span className="hidden text-sm text-muted-foreground sm:inline">
                    {t('Espace professeur')}
                </span>
                <span className="hidden sm:inline" aria-hidden="true">
                    /
                </span>
                <Breadcrumbs breadcrumbs={breadcrumbs} />
            </div>
            <ModelControl />
            <LanguageSwitcher />
            <SessionClock />
            <Button
                type="button"
                variant="outline"
                size="icon"
                className="shrink-0"
                aria-label={
                    dark
                        ? t('Activer le mode clair')
                        : t('Activer le mode sombre')
                }
                title={
                    dark
                        ? t('Activer le mode clair')
                        : t('Activer le mode sombre')
                }
                onClick={() => updateAppearance(dark ? 'light' : 'dark')}
            >
                {dark ? (
                    <Sun aria-hidden="true" />
                ) : (
                    <Moon aria-hidden="true" />
                )}
            </Button>
        </header>
    );
}
