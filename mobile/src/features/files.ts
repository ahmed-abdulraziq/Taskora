import { Directory, File, Paths } from 'expo-file-system';
import {
    launchCameraAsync,
    launchImageLibraryAsync,
    requestCameraPermissionsAsync,
    type ImagePickerAsset,
} from 'expo-image-picker';
import { shareAsync } from 'expo-sharing';
import { openBrowserAsync } from 'expo-web-browser';
import { Platform } from 'react-native';
import { api, connection } from '@/api/client';
import type { FileItem } from '@/api/types';

/** A photo picked to go with a comment or a message. */
export type Photo = { uri: string; name: string; web?: Blob };

/** The server takes this many files at a time (FileRules::MAX_FILES). */
export const MAX_PHOTOS = 10;

const OPTIONS = { mediaTypes: ['images' as const], quality: 0.7 };

function toPhoto(asset: ImagePickerAsset): Photo {
    return {
        uri: asset.uri,
        name: asset.fileName ?? asset.uri.split('/').pop() ?? 'photo.jpg',
        web: asset.file,
    };
}

export async function pickPhotos(room: number): Promise<Photo[]> {
    const result = await launchImageLibraryAsync({
        ...OPTIONS,
        allowsMultipleSelection: true,
        selectionLimit: room,
    });

    return (result.assets ?? []).slice(0, room).map(toPhoto);
}

/** Null when the person doesn't let the app use the camera. */
export async function takePhoto(): Promise<Photo[] | null> {
    if (!(await requestCameraPermissionsAsync()).granted) {
        return null;
    }

    const result = await launchCameraAsync(OPTIONS);

    return (result.assets ?? []).map(toPhoto);
}

/** What a comment or a message sends: fields, lists and photos. */
export function toForm(
    fields: Record<string, string | number[]>,
    photos: Photo[],
): FormData {
    const form = new FormData();

    for (const [name, value] of Object.entries(fields)) {
        if (Array.isArray(value)) {
            value.forEach((id) => form.append(`${name}[]`, String(id)));
        } else {
            form.append(name, value);
        }
    }

    for (const photo of photos) {
        // Expo's fetch reads the file itself; it has no { uri } parts.
        const file = photo.web ?? (new File(photo.uri) as unknown as Blob);
        form.append('files[]', file, photo.name);
    }

    return form;
}

/** Opens an attachment by a link that works for a few minutes. */
export async function openFile(file: Pick<FileItem, 'id'>): Promise<void> {
    const { data } = await api<{ data: { url: string } }>(
        `files/${file.id}/download`,
    );
    await openBrowserAsync(data.url);
}

/** Fetches a PDF only this person may see, and hands it to the phone. */
export async function openPdf(path: string, name: string): Promise<void> {
    const url = `${connection.server}/api/v1/${path}`;
    const headers = {
        Authorization: `Bearer ${connection.token}`,
        'X-Company': connection.company ?? '',
        'Accept-Language': connection.locale,
    };

    if (Platform.OS === 'web') {
        const blob = await (await fetch(url, { headers })).blob();
        window.open(URL.createObjectURL(blob));

        return;
    }

    const folder = new Directory(Paths.cache, 'pdf');
    folder.create({ idempotent: true });
    const file = await File.downloadFileAsync(url, new File(folder, name), {
        headers,
        idempotent: true,
    });
    await shareAsync(file.uri, { mimeType: 'application/pdf' });
}
