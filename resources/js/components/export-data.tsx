import { Form } from '@inertiajs/react';
import { Download } from 'lucide-react';
import { useTranslation } from 'react-i18next';
import AccountDataController from '@/actions/App/Http/Controllers/Settings/AccountDataController';
import Heading from '@/components/heading';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';

/**
 * Asks for a copy of everything Taskora holds about the user (T-603).
 */
export default function ExportData() {
    const { t } = useTranslation();

    return (
        <div className="space-y-6">
            <Heading
                variant="small"
                title={t('exportData.title')}
                description={t('exportData.description')}
            />
            <Form
                {...AccountDataController.exportMethod.form()}
                options={{ preserveScroll: true }}
            >
                {({ processing }) => (
                    <Button
                        variant="outline"
                        disabled={processing}
                        data-test="export-data-button"
                    >
                        {processing ? <Spinner /> : <Download />}
                        {t('exportData.button')}
                    </Button>
                )}
            </Form>
        </div>
    );
}
