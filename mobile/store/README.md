# For the stores

`ar` and `en` have what Google Play and the App Store ask for: the
listing's text (`listing.md`) and the pictures. `play-*.jpg` are for
Google Play, `iphone-*.jpg` for the App Store (6.9 inch), and
`play-banner.jpg` is Google Play's feature graphic. The icon is
`../assets/icon.png`; Google Play wants it at 512 × 512.

To make the pictures again, with a freshly seeded Taskora on port 8123
(on a Linux machine, or an emulator open in place of `-d linux`, after
`flutter create --platforms linux .`):

```bash
cd mobile
flutter test integration_test/store_test.dart -d linux --dart-define=E2E_SERVER=http://127.0.0.1:8123
cd ..
node mobile/store/images.mjs
```

## What the stores ask about the data

- Collected, linked to the person, never used for tracking or ads: name
  and email, photos and files they attach, messages, and what they do at
  work (tasks, time, attendance, leave, pay).
- Precise location, only at the moment someone clocks in or out at a
  company that checks where. It is compared on the server and not kept, so
  it is used for the app to work and not collected for anything else.
- Sent over HTTPS. People can delete their account from Settings in the
  app, or from the web.
- A demo account goes in the review notes: the reviewer needs a server
  address and a sign-in.
- Privacy policy: `/privacy` on the server.
