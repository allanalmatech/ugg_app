# Android app: building and releasing

Needs Flutter 3.50 or newer, JDK 17 or newer, the Android SDK (platform 36) and about 4 GB of free memory. Android 7 or newer is supported.

## Server address

```sh
cd mobile
cp config/production.example.json config/production.json   # put the real https address in it
cp config/staging.example.json config/staging.json
```

The address is the only setting. Nothing secret goes into the app. A staging or production build with a plain `http` address refuses to start.

| Build | Command |
|---|---|
| On an emulator, against your own computer | `flutter run --flavor staging --dart-define-from-file=config/development.json` |
| Test version for officers ("UGG test") | `flutter build apk --debug --flavor staging --dart-define-from-file=config/staging.json` |
| Release file | `flutter build apk --release --flavor production --dart-define-from-file=config/production.json` |
| For Google Play | `flutter build appbundle --release --flavor production --dart-define-from-file=config/production.json` |

The test and release versions can be on one phone together.

## Signing key, once

The group must own this key. If it is lost, phones cannot update the app and must install it again.

```sh
keytool -genkey -v -keystore ugg-release.jks -keyalg RSA -keysize 4096 -validity 10000 -alias ugg
```

Write `mobile/android/key.properties` (never committed):

```
storeFile=/safe/place/ugg-release.jks
storePassword=...
keyAlias=ugg
keyPassword=...
```

Keep two copies of the key and its passwords, held by two officers. Without this file the release build is unsigned and no phone will install it. Check a finished file with `apksigner verify --print-certs`.

## Each release

1. Raise `version` in `pubspec.yaml`; the number after `+` must grow each time.
2. Run `flutter analyze` and `flutter test`, and the live test in `docs/testing.md`.
3. Update the server first, then the app.
4. On a real phone: sign in, take a two-page photograph, send it, switch to flight mode, write a note, come back online, sign out.
