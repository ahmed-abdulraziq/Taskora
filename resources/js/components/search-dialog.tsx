import { router } from '@inertiajs/react';
import type { LucideIcon } from 'lucide-react';
import {
    Briefcase,
    CornerDownLeft,
    File,
    FileCheck,
    FileText,
    Folder,
    Handshake,
    ListChecks,
    Search,
    User,
    Video,
} from 'lucide-react';
import type { KeyboardEvent } from 'react';
import { useCallback, useEffect, useRef, useState } from 'react';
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
    useSidebar,
} from '@/components/ui/sidebar';
import { Spinner } from '@/components/ui/spinner';
import { useCompany } from '@/hooks/use-company';
import { useHotkey } from '@/hooks/use-hotkey';
import { useSearchResults } from '@/hooks/use-search-results';
import type { SearchResult } from '@/lib/search';
import { MIN_SEARCH, SEARCH_KINDS, searchResultUrl } from '@/lib/search';
import { cn, toUrl } from '@/lib/utils';
import type { NavItem } from '@/types';

const ICONS: Record<SearchResult['kind'], LucideIcon> = {
    task: ListChecks,
    project: Folder,
    client: Briefcase,
    lead: Handshake,
    person: User,
    meeting: Video,
    quote: FileText,
    statement: FileCheck,
    file: File,
};

const LIST_ID = 'search-results';

type Row = {
    key: string;
    url: string;
    icon?: NavItem['icon'];
    title: string;
    detail?: string | null;
    ref?: string | null;
    done?: boolean;
};

/**
 * The sidebar's search box. Ctrl+K (⌘K on a Mac) opens it from anywhere.
 * It jumps between pages, and finds tasks, projects, clients, people,
 * meetings, files and ERP documents. Arrows move, Enter opens.
 */
export function SearchDialog({ items }: { items: NavItem[] }) {
    const { t } = useTranslation();
    const [open, setOpen] = useState(false);
    const openSearch = useCallback(() => setOpen(true), []);
    useHotkey('k', openSearch);
    const { setOpenMobile } = useSidebar();

    // On a phone the menu it was opened from closes too.
    const close = () => {
        setOpen(false);
        setOpenMobile(false);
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
                <DialogContent className="top-[12svh] translate-y-0 gap-0 overflow-hidden p-0 sm:max-w-xl">
                    <DialogTitle className="sr-only">
                        {t('nav.search')}
                    </DialogTitle>
                    <DialogDescription className="sr-only">
                        {t('nav.searchPlaceholder')}
                    </DialogDescription>
                    <SearchPanel items={items} onDone={close} />
                </DialogContent>
            </Dialog>
        </>
    );
}

function SearchPanel({
    items,
    onDone,
}: {
    items: NavItem[];
    onDone: () => void;
}) {
    const { t, i18n } = useTranslation();
    const { company } = useCompany();
    const [query, setQuery] = useState('');
    const [active, setActive] = useState(0);
    const list = useRef<HTMLDivElement>(null);
    const { results, loading, failed } = useSearchResults(
        query,
        company !== null,
    );
    const words = query.trim().toLocaleLowerCase();
    const sales = !!company?.erp && company.permissions.includes('erp.sales');

    const describe = (result: SearchResult) =>
        result.kind === 'meeting' && result.detail
            ? new Date(result.detail).toLocaleDateString(i18n.language, {
                  dateStyle: 'medium',
              })
            : result.detail;

    const groups: { title: string; rows: Row[] }[] = [
        {
            title: t('search.kinds.page'),
            rows: items
                .filter((item) =>
                    t(item.title).toLocaleLowerCase().includes(words),
                )
                .slice(0, words === '' ? undefined : 4)
                .map((item) => ({
                    key: `page-${item.title}`,
                    url: toUrl(item.href),
                    icon: item.icon,
                    title: t(item.title),
                })),
        },
        ...SEARCH_KINDS.map((kind) => ({
            title: t(`search.kinds.${kind}`),
            rows: results
                .filter((result) => result.kind === kind)
                .map((result) => ({
                    key: `${kind}-${result.id}`,
                    url: searchResultUrl(result, sales),
                    icon: ICONS[kind],
                    title: result.title,
                    detail: describe(result),
                    ref: result.ref === result.title ? null : result.ref,
                    done: result.done,
                })),
        })),
    ].filter((group) => group.rows.length > 0);
    const rows = groups.flatMap((group) => group.rows);
    const current = Math.min(active, rows.length - 1);

    useEffect(() => {
        list.current
            ?.querySelector('[aria-selected="true"]')
            ?.scrollIntoView({ block: 'nearest' });
    }, [current]);

    const go = (row: Row | undefined) => {
        if (row) {
            onDone();
            router.visit(row.url);
        }
    };

    const onKeyDown = (event: KeyboardEvent) => {
        // Enter also ends a word in some keyboards: that isn't a choice.
        if (event.nativeEvent.isComposing) {
            return;
        }

        const step = { ArrowDown: 1, ArrowUp: -1 }[event.key];

        if (step && rows.length > 0) {
            event.preventDefault();
            setActive((current + step + rows.length) % rows.length);
        } else if (event.key === 'Enter') {
            event.preventDefault();
            go(rows[current]);
        }
    };

    return (
        <>
            <div className="flex items-center gap-2 border-b ps-4 pe-12">
                {loading ? (
                    <Spinner className="size-4 text-muted-foreground" />
                ) : (
                    <Search className="size-4 text-muted-foreground" />
                )}
                <input
                    autoFocus
                    value={query}
                    onChange={(event) => {
                        setQuery(event.target.value);
                        setActive(0);
                    }}
                    onKeyDown={onKeyDown}
                    placeholder={t('nav.searchPlaceholder')}
                    aria-label={t('nav.search')}
                    role="combobox"
                    aria-expanded
                    aria-controls={LIST_ID}
                    aria-activedescendant={
                        rows[current] && `search-${rows[current].key}`
                    }
                    maxLength={100}
                    className="h-12 min-w-0 flex-1 bg-transparent text-sm outline-none placeholder:text-muted-foreground"
                    data-test="search-input"
                />
            </div>
            <div
                ref={list}
                id={LIST_ID}
                role="listbox"
                aria-label={t('nav.search')}
                className="max-h-[60svh] overflow-y-auto p-2"
            >
                {groups.map((group) => (
                    <div
                        key={group.title}
                        role="group"
                        aria-label={group.title}
                        className="pb-1"
                    >
                        <p className="px-3 pt-2 pb-1 text-xs font-medium text-muted-foreground">
                            {group.title}
                        </p>
                        {group.rows.map((row) => (
                            <SearchRow
                                key={row.key}
                                row={row}
                                active={row === rows[current]}
                                onPoint={() => setActive(rows.indexOf(row))}
                                onOpen={() => go(row)}
                            />
                        ))}
                    </div>
                ))}
                {rows.length === 0 && (
                    <p className="px-3 py-6 text-center text-sm text-muted-foreground">
                        {loading ? t('search.searching') : t('search.nothing')}
                    </p>
                )}
            </div>
            <p
                className="border-t px-4 py-3 text-xs text-muted-foreground"
                role="status"
            >
                {failed
                    ? t('search.failed')
                    : words.length < MIN_SEARCH
                      ? t('search.hint')
                      : t('search.keys')}
            </p>
        </>
    );
}

function SearchRow({
    row,
    active,
    onPoint,
    onOpen,
}: {
    row: Row;
    active: boolean;
    onPoint: () => void;
    onOpen: () => void;
}) {
    return (
        <button
            type="button"
            id={`search-${row.key}`}
            role="option"
            aria-selected={active}
            tabIndex={-1}
            onMouseMove={onPoint}
            onClick={onOpen}
            className={cn(
                'flex w-full items-center gap-3 rounded-md px-3 py-2 text-start text-sm',
                active && 'bg-accent',
            )}
        >
            {row.icon && (
                <row.icon className="size-4 shrink-0 text-muted-foreground" />
            )}
            <span className="min-w-0 flex-1">
                <span
                    className={cn(
                        'block truncate',
                        row.done && 'text-muted-foreground line-through',
                    )}
                    dir="auto"
                >
                    {row.title}
                </span>
                {row.detail && (
                    <span className="block truncate text-xs text-muted-foreground">
                        <bdi>{row.detail}</bdi>
                    </span>
                )}
            </span>
            {row.ref && (
                <span
                    className="shrink-0 font-latin text-xs text-muted-foreground"
                    dir="ltr"
                >
                    {row.ref}
                </span>
            )}
            {active && (
                <CornerDownLeft className="size-3.5 shrink-0 text-muted-foreground" />
            )}
        </button>
    );
}
