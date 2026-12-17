import { Languages } from 'lucide-react';
import { useTranslation } from 'react-i18next';
import { Button } from '@/components/ui/button';
import { useLocale } from '@/hooks/use-locale';
import { cn } from '@/lib/utils';

/**
 * One button that flips between Arabic and English. Its label is the
 * other language, written in that language, so anyone can find it.
 */
export function LanguageSwitcher({
    className,
    variant = 'outline',
}: {
    className?: string;
    variant?: 'outline' | 'ghost';
}) {
    const { t } = useTranslation();
    const { toggleLocale } = useLocale();

    return (
        <Button
            type="button"
            variant={variant}
            size="sm"
            className={cn('gap-2', className)}
            onClick={toggleLocale}
            data-test="language-switcher"
        >
            <Languages className="size-4" />
            {t('language.switchTo')}
        </Button>
    );
}
