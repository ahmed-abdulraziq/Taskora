import { FileText, Paperclip } from 'lucide-react-native';
import { Pressable, StyleSheet } from 'react-native';
import { formatBytes } from '@web/lib/files';
import type { FileItem } from '@/api/types';
import { useErrorText } from '@/lib/query';
import { useTheme } from '@/lib/theme';
import { Text } from '@/ui/kit';
import { useToast } from '@/ui/toast';
import { openFile } from './files';

/** Files on a comment or a message; a press opens one. */
export function Attachments({ files }: { files: FileItem[] }) {
    const { colors } = useTheme();
    const toast = useToast();
    const errorText = useErrorText();

    return files.map((file) => {
        const Icon = file.can.download ? FileText : Paperclip;

        return (
            <Pressable
                key={file.id}
                accessibilityRole="button"
                disabled={!file.can.download}
                onPress={() => {
                    openFile(file).catch((error: unknown) =>
                        toast(errorText(error), 'error'),
                    );
                }}
                style={[
                    styles.file,
                    {
                        backgroundColor: colors.surface,
                        borderColor: colors.border,
                    },
                ]}
            >
                <Icon size={18} color={colors.primary} />
                <Text size="small" numberOfLines={1} style={{ flexShrink: 1 }}>
                    {file.name}
                </Text>
                <Text size="tiny" color="muted">
                    {formatBytes(file.size)}
                </Text>
            </Pressable>
        );
    });
}

const styles = StyleSheet.create({
    file: {
        flexDirection: 'row',
        alignItems: 'center',
        gap: 8,
        borderWidth: StyleSheet.hairlineWidth,
        borderRadius: 10,
        paddingHorizontal: 10,
        paddingVertical: 8,
    },
});
