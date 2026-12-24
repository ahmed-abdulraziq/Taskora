# Companies' own storage

An Owner or Admin can keep the company's files in online storage the company
already has (Settings → File storage). New uploads, chat attachments, expense
receipts and signed contracts go there; exports, logos and backups stay on the
platform.

## Services connected with a key

Amazon S3, Google Cloud Storage (HMAC keys), Azure Blob Storage, Cloudflare R2,
Backblaze B2 and Wasabi need nothing on the server. The address is worked out
from the region and account, so nobody can point the server at another host.

## Services people sign in to

Google Drive, OneDrive/SharePoint, Dropbox and Box need one app each, made once
by whoever runs the platform. A service without an app shows as "coming soon".
After changing `.env`, run `php artisan config:cache` in production.

| Service               | Where to make the app                                                                             | Redirect address                                     | Permissions                                                                                             |
| --------------------- | ------------------------------------------------------------------------------------------------- | ---------------------------------------------------- | ------------------------------------------------------------------------------------------------------- |
| Google Drive          | Google Cloud console, OAuth client of type "Web application", with the Google Drive API turned on | `APP_URL/integrations/storage/google_drive/callback` | `drive.file`                                                                                            |
| OneDrive / SharePoint | Microsoft Entra, "Accounts in any organizational directory and personal Microsoft accounts"       | `APP_URL/integrations/storage/onedrive/callback`     | Delegated: `offline_access`, `User.Read`, `Files.ReadWrite`; `Sites.ReadWrite.All` for SharePoint sites |
| Dropbox               | Dropbox App Console, scoped access, "App folder"                                                  | `APP_URL/integrations/storage/dropbox/callback`      | `account_info.read`, `files.content.write`, `files.content.read`                                        |
| Box                   | Box Developer Console, custom app with user authentication (OAuth 2.0)                            | `APP_URL/integrations/storage/box/callback`          | Read and write all files and folders                                                                    |

Put each app's ID and secret in the `STORAGE_*` settings (see `.env.example`).

## How it works

- `file_versions.disk` (and the receipt and contract columns) says `company:{id}`
  for a file in a company's storage; the path is its key or the service's id.
- Connecting stores, reads back and deletes a test file before anything is saved.
- An upload that fails there fails with the reason; it never falls back to the
  platform on its own. When only the company can fix it, its Owners and Admins
  get an email, at most once a day.
- Moving files runs on the queue, a batch at a time. It needs a worker.
- Files in a company's storage don't count towards its plan's space, and they
  stay there when the company is deleted from Taskora.
- Downloads go through the server, which needs temporary disk space for them.
