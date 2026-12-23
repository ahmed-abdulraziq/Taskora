import { Image } from 'expo-image';
import { Camera, ImagePlus, SendHorizontal, X } from 'lucide-react-native';
import { useState } from 'react';
import { useTranslation } from 'react-i18next';
import {
    ActivityIndicator,
    Platform,
    Pressable,
    ScrollView,
    StyleSheet,
    TextInput,
    View,
} from 'react-native';
import { useSafeAreaInsets } from 'react-native-safe-area-context';
import { matchPeople, mentionedIds, mentionQuery } from '@web/lib/chat';
import type { Person } from '@/api/types';
import { useLocale } from '@/lib/locale';
import { useTheme } from '@/lib/theme';
import { Avatar, IconButton, Picker, Text } from '@/ui/kit';
import { FONT, useTextStart } from '@/ui/text';
import { useToast } from '@/ui/toast';
import { MAX_PHOTOS, pickPhotos, takePhoto, type Photo } from './files';

export type Draft = { body: string; mentionIds: number[]; photos: Photo[] };

/**
 * Where comments and messages are written: text with @mentions, and
 * photos. What was typed stays until the server has it.
 */
export function Composer({
    placeholder,
    people,
    onSend,
}: {
    placeholder: string;
    people: Person[];
    onSend: (draft: Draft) => Promise<unknown>;
}) {
    const { t } = useTranslation();
    const { colors } = useTheme();
    const { rtl } = useLocale();
    const insets = useSafeAreaInsets();
    const start = useTextStart();
    const toast = useToast();
    const [body, setBody] = useState('');
    const [caret, setCaret] = useState(0);
    const [photos, setPhotos] = useState<Photo[]>([]);
    const [attaching, setAttaching] = useState(false);
    const [busy, setBusy] = useState(false);
    const mention = mentionQuery(body, Math.min(caret, body.length));
    const matches = mention ? matchPeople(people, mention.query) : [];
    const empty = body.trim() === '' && photos.length === 0;

    const complete = (person: Person) => {
        if (mention) {
            const before = `${body.slice(0, mention.start)}@${person.name} `;
            setBody(before + body.slice(caret));
            setCaret(before.length);
        }
    };

    const attach = async (from: 'camera' | 'library') => {
        setAttaching(false);
        const picked =
            from === 'camera'
                ? await takePhoto()
                : await pickPhotos(MAX_PHOTOS - photos.length);

        if (picked === null) {
            toast(t('mobile.photos.noCamera'), 'error');
        } else {
            setPhotos((now) => [...now, ...picked].slice(0, MAX_PHOTOS));
        }
    };

    const send = async () => {
        setBusy(true);

        try {
            await onSend({
                body: body.trim(),
                mentionIds: mentionedIds(body, people),
                photos,
            });
            setBody('');
            setPhotos([]);
        } catch {
            // The action has said why; the text stays to try again.
        } finally {
            setBusy(false);
        }
    };

    return (
        <View
            style={[
                styles.bar,
                {
                    backgroundColor: colors.background,
                    borderColor: colors.border,
                    paddingBottom: insets.bottom + 8,
                },
            ]}
        >
            {matches.map((person) => (
                <Pressable
                    key={person.id}
                    accessibilityRole="button"
                    onPress={() => complete(person)}
                    style={styles.person}
                >
                    <Avatar person={person} size={26} />
                    <Text size="small">{person.name}</Text>
                </Pressable>
            ))}
            {photos.length > 0 && (
                <ScrollView
                    horizontal
                    keyboardShouldPersistTaps="handled"
                    contentContainerStyle={{ gap: 8 }}
                >
                    {photos.map((photo) => (
                        <Pressable
                            key={photo.uri}
                            accessibilityRole="button"
                            accessibilityLabel={`${t('common.remove')} ${photo.name}`}
                            onPress={() =>
                                setPhotos((now) =>
                                    now.filter((p) => p.uri !== photo.uri),
                                )
                            }
                        >
                            <Image source={photo.uri} style={styles.photo} />
                            <View style={styles.drop}>
                                <X size={14} color="#fff" />
                            </View>
                        </Pressable>
                    ))}
                </ScrollView>
            )}
            <View style={styles.line}>
                <IconButton
                    icon={ImagePlus}
                    label={t('collaboration.comments.attach')}
                    color="muted"
                    disabled={busy || photos.length >= MAX_PHOTOS}
                    onPress={() => setAttaching(true)}
                />
                <TextInput
                    value={body}
                    onChangeText={setBody}
                    onSelectionChange={(e) =>
                        setCaret(e.nativeEvent.selection.end)
                    }
                    placeholder={placeholder}
                    accessibilityLabel={placeholder}
                    placeholderTextColor={colors.muted}
                    multiline
                    // A browser gives a text box two lines unless told.
                    rows={Platform.OS === 'web' ? 1 : undefined}
                    style={[
                        styles.input,
                        start,
                        { color: colors.text, backgroundColor: colors.surface },
                    ]}
                />
                {busy ? (
                    <View style={styles.busy}>
                        <ActivityIndicator color={colors.primary} />
                    </View>
                ) : (
                    <View style={rtl && { transform: [{ scaleX: -1 }] }}>
                        <IconButton
                            icon={SendHorizontal}
                            label={t('chat.send')}
                            color="primary"
                            filled
                            disabled={empty}
                            onPress={() => void send()}
                        />
                    </View>
                )}
            </View>
            <Picker
                open={attaching}
                onClose={() => setAttaching(false)}
                title={t('collaboration.comments.attach')}
                options={[
                    {
                        value: 'camera' as const,
                        label: t('mobile.photos.camera'),
                        lead: <Camera size={20} color={colors.muted} />,
                    },
                    {
                        value: 'library' as const,
                        label: t('mobile.photos.library'),
                        lead: <ImagePlus size={20} color={colors.muted} />,
                    },
                ]}
                onPick={(from) => void attach(from)}
            />
        </View>
    );
}

const styles = StyleSheet.create({
    bar: {
        borderTopWidth: StyleSheet.hairlineWidth,
        paddingHorizontal: 10,
        paddingTop: 8,
        gap: 8,
    },
    person: {
        flexDirection: 'row',
        alignItems: 'center',
        gap: 10,
        paddingHorizontal: 6,
        minHeight: 40,
    },
    photo: { width: 64, height: 64, borderRadius: 10 },
    drop: {
        position: 'absolute',
        top: 4,
        end: 4,
        borderRadius: 10,
        padding: 3,
        backgroundColor: 'rgba(0,0,0,0.6)',
    },
    line: { flexDirection: 'row', alignItems: 'flex-end', gap: 6 },
    input: {
        flex: 1,
        minHeight: 42,
        maxHeight: 140,
        borderRadius: 21,
        paddingHorizontal: 16,
        paddingVertical: 10,
        fontFamily: FONT.regular,
        fontSize: 15,
    },
    busy: {
        width: 40,
        height: 40,
        alignItems: 'center',
        justifyContent: 'center',
    },
});
