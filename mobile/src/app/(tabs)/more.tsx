import { useRouter } from 'expo-router';
import {
    Bell,
    CalendarCheck,
    Check,
    Clock,
    Fingerprint,
    LogOut,
    Settings,
    Wallet,
} from 'lucide-react-native';
import { useTranslation } from 'react-i18next';
import { View } from 'react-native';
import { useMyErp } from '@/features/erp';
import { useSession } from '@/lib/session';
import { useTheme } from '@/lib/theme';
import { confirm } from '@/ui/confirm';
import { Avatar, Card, Count, Page, Row, Rows, Section, Text } from '@/ui/kit';

export default function More() {
    const { t } = useTranslation();
    const router = useRouter();
    const { colors } = useTheme();
    const { user, company, companies, switchCompany, signOut } = useSession();
    const erp = useMyErp().data?.data;

    return (
        <Page>
            <Card style={{ flexDirection: 'row', alignItems: 'center' }}>
                <Avatar person={user} size={48} />
                <View style={{ flex: 1 }}>
                    <Text size="heading">{user?.name}</Text>
                    <Text size="small" color="muted">
                        {user?.email}
                    </Text>
                </View>
            </Card>

            <Rows>
                <Row
                    first
                    icon={Bell}
                    title={t('collaboration.notifications.title')}
                    chevron
                    onPress={() => router.push('/notifications')}
                />
                <Row
                    icon={Clock}
                    title={t('time.title')}
                    chevron
                    onPress={() => router.push('/time')}
                />
            </Rows>

            {erp && (
                <Section title={t('nav.erpMe')}>
                    <Rows>
                        <Row
                            first
                            icon={Fingerprint}
                            title={t('nav.erpAttendance')}
                            chevron
                            onPress={() => router.push('/attendance')}
                        />
                        <Row
                            icon={CalendarCheck}
                            title={t('nav.erpLeave')}
                            end={<Count n={erp.review.leave} />}
                            chevron
                            onPress={() => router.push('/leave')}
                        />
                        <Row
                            icon={Wallet}
                            title={t('nav.erpPayslips')}
                            chevron
                            onPress={() => router.push('/payslips')}
                        />
                    </Rows>
                </Section>
            )}

            {companies.length > 1 && (
                <Section title={t('nav.switchCompany')}>
                    <Rows>
                        {companies.map((c, i) => (
                            <Row
                                key={c.id}
                                first={i === 0}
                                lead={
                                    <Avatar
                                        person={{
                                            name: c.name,
                                            avatar_url: c.logo_url,
                                        }}
                                        size={30}
                                    />
                                }
                                title={c.name}
                                detail={t(`roles.${c.role}`)}
                                end={
                                    c.id === company?.id ? (
                                        <Check
                                            size={18}
                                            color={colors.primary}
                                        />
                                    ) : undefined
                                }
                                onPress={() => switchCompany(c.slug)}
                            />
                        ))}
                    </Rows>
                </Section>
            )}

            <Rows>
                <Row
                    first
                    icon={Settings}
                    title={t('common.settings')}
                    chevron
                    onPress={() => router.push('/settings')}
                />
                <Row
                    icon={LogOut}
                    danger
                    title={t('common.logOut')}
                    onPress={() =>
                        confirm(
                            t('mobile.confirmLogOut'),
                            t('common.logOut'),
                            () => void signOut(),
                        )
                    }
                />
            </Rows>
        </Page>
    );
}
