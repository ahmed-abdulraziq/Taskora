import { router } from '@inertiajs/react';
import { CornerDownLeft, Search } from 'lucide-react';
import { useCallback, useMemo, useState } from 'react';
import { useTranslation } from 'react-i18next';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogTitle,
} from '@/components/ui/dialog';
import {
    SidebarMenu,
    SidebarMenuButton,
    SidebarMenuItem,
} from '@/components/ui/sidebar';
import { useHotkey } from '@/hooks/use-hotkey';
import { toUrl } from '@/lib/utils';
import type { NavItem } from '@/types';

/**
 * The sidebar's search box. Ctrl+K (⌘K on a Mac) opens it from anywhere.
 * For now it jumps between pages; projects, tasks and people join the
 * results as those features land.
 */
export function SearchDialog({ items }: { items: NavItem[] }) {
    const { t } = useTranslation();
    const [open, setOpen] = useState(false);
    const [query, setQuery] = useState('');

    const openSearch = useCallback(() => setOpen(true), []);
    useHotkey('k', openSearch);

    const results = useMemo(() => {
        const needle = query.trim().toLocaleLowerCase();

        return items.filter((item) =>
            t(item.title).toLocaleLowerCase().includes(needle),
        );
    }, [items, query, t]);

    const go = (item: NavItem) => {
        setOpen(false);
        setQuery('');
        router.visit(toUrl(item.href));
    };

    return (
        <>
            <SidebarMenu>
                <SidebarMenuItem>
                    <SidebarMenuButton
                        onClick={openSearch}
                        className="bg-sidebar-accent text-muted-foreground"
                        tooltip={{ children: t('nav.search') }}
                        data-test="open-search"
                    >
                        <Search />
                        <span>{t('nav.search')}</span>
                        <kbd
                            className="ms-auto rounded border bg-background px-1.5 font-latin text-[10px] text-muted-foreground"
                            dir="ltr"
                        >
                            {t('nav.shortcut')}
                        </kbd>
                    </SidebarMenuButton>
                </SidebarMenuItem>
            </SidebarMenu>

            <Dialog open={open} onOpenChange={setOpen}>
                <DialogContent className="gap-0 overflow-hidden p-0 sm:max-w-lg">
                    <DialogTitle className="sr-only">
                        {t('nav.search')}
                    </DialogTitle>
                    <DialogDescription className="sr-only">
                        {t('nav.searchPlaceholder')}
                    </DialogDescription>
                    <form
                        className="flex items-center gap-2 border-b px-4"
                        onSubmit={(event) => {
                            event.preventDefault();

                            if (results[0]) {
                                go(results[0]);
                            }
                        }}
                    >
                        <Search className="size-4 text-muted-foreground" />
                        <input
                            autoFocus
                            value={query}
                            onChange={(event) => setQuery(event.target.value)}
                            placeholder={t('nav.searchPlaceholder')}
                            aria-label={t('nav.search')}
                            className="h-12 flex-1 bg-transparent text-sm outline-none placeholder:text-muted-foreground"
                            data-test="search-input"
                        />
                    </form>
                    <ul className="max-h-80 overflow-y-auto p-2">
                        {results.map((item) => (
                            <li key={item.title}>
                                <button
                                    type="button"
                                    onClick={() => go(item)}
                                    className="flex w-full items-center gap-3 rounded-md px-3 py-2 text-start text-sm hover:bg-accent focus-visible:bg-accent focus-visible:outline-none"
                                >
                                    {item.icon && (
                                        <item.icon className="size-4 text-muted-foreground" />
                                    )}
                                    <span className="flex-1">
                                        {t(item.title)}
                                    </span>
                                    <CornerDownLeft className="size-3.5 text-muted-foreground" />
                                </button>
                            </li>
                        ))}
                    </ul>
                    <p className="border-t px-4 py-3 text-xs text-muted-foreground">
                        {t('nav.searchEmpty')}
                    </p>
                </DialogContent>
            </Dialog>
        </>
    );
}
