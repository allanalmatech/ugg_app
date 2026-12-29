import 'dart:async';

import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:http/http.dart' as http;

import 'api.dart';
import 'drafts.dart';
import 'models.dart';
import 'store.dart';

const apiBase = String.fromEnvironment('API_BASE_URL');
const appEnvironment = String.fromEnvironment('APP_ENVIRONMENT', defaultValue: 'development');

final secretsProvider = Provider<SecretStore>((ref) => KeystoreSecrets());
final httpProvider = Provider<http.Client>((ref) => http.Client());
final baseProvider = Provider<String>((ref) => apiBase);

/// Set in main(), once the app's private folder is known.
final vaultProvider = Provider<DraftVault>((ref) => throw UnimplementedError());

final apiProvider = Provider<Api>((ref) {
  final api = Api(ref.watch(httpProvider), ref.watch(secretsProvider), ref.watch(baseProvider));
  api.onNetwork = (offline) => ref.read(offlineProvider.notifier).set(offline);
  api.onSignedOut = () => ref.read(sessionProvider.notifier).expired();
  return api;
});

class OfflineFlag extends Notifier<bool> {
  @override
  bool build() => false;
  void set(bool value) {
    if (state != value) state = value;
  }
}

final offlineProvider = NotifierProvider<OfflineFlag, bool>(OfflineFlag.new);

class Session {
  const Session(this.user, this.definitions);
  final User user;

  /// Null until the person has chosen their own password.
  final Definitions? definitions;
}

class SessionNotifier extends AsyncNotifier<Session?> {
  Api get _api => ref.read(apiProvider);

  @override
  Future<Session?> build() async {
    if (await ref.read(secretsProvider).read('refresh') == null) return null;
    try {
      return await _load(User((await _api.get('/auth/me'))['user'] as Json));
    } on ApiError catch (e) {
      if (e.status == 401) return null;
      rethrow;
    }
  }

  Future<Session> _load(User user) async => Session(user, user.mustChangePassword ? null : Definitions(await _api.get('/definitions')));

  Future<void> signIn(String login, String password) async {
    final data = await _api.signIn(login, password);
    state = AsyncData(await _load(User(data['user'] as Json)));
  }

  Future<void> changePassword(String current, String replacement) async {
    final data = await _api.changePassword(current, replacement);
    state = AsyncData(await _load(User(data['user'] as Json)));
  }

  /// The server ended the session. Encrypted drafts stay for the same person's next sign-in.
  void expired() {
    if (state.value != null) state = const AsyncData(null);
  }

  Future<void> signOut() async {
    try {
      await _api.post('/auth/logout');
    } on ApiError {
      // Already signed out on the server.
    } on OfflineError {
      // The phone is cleared anyway; the tokens run out by themselves.
    }
    await ref.read(vaultProvider).clear();
    await ref.read(secretsProvider).clear();
    state = const AsyncData(null);
  }
}

final sessionProvider = AsyncNotifierProvider<SessionNotifier, Session?>(SessionNotifier.new, retry: (_, _) => null);

/// Reads an address and keeps the answer only while a screen shows it.
final readProvider = FutureProvider.autoDispose.family<Json, String>((ref, path) {
  ref.watch(sessionProvider.select((s) => s.value?.user.id));
  return ref.watch(apiProvider).get(path);
}, retry: (_, _) => null);

final imageProvider = FutureProvider.autoDispose.family((ref, String path) => ref.watch(apiProvider).bytes(path), retry: (_, _) => null);

class DraftsNotifier extends AsyncNotifier<List<Draft>> {
  DraftVault get _vault => ref.read(vaultProvider);
  String? _owner;
  final Map<String, double> progress = {};
  bool _busy = false;

  @override
  Future<List<Draft>> build() async {
    _owner = ref.watch(sessionProvider.select((s) => s.value?.user.id));
    return _owner == null ? [] : _vault.list(_owner!);
  }

  Future<void> _reload() async => state = AsyncData(_owner == null ? [] : await _vault.list(_owner!));

  /// Stores the work on the phone first, then tries to send it. Returns the server's answer, or null if it is waiting.
  Future<Json?> add({required String title, required String path, required Json fields, List<UploadFile> files = const [], String? id}) async {
    final draft = Draft(id: id ?? newKey(), owner: _owner!, title: title, path: path, fields: fields, files: [for (final f in files) f.name], createdAt: DateTime.now().toUtc().toIso8601String());
    await _vault.save(draft, files);
    await _reload();
    return send(draft);
  }

  /// The draft's id goes with every attempt, so the server saves it once however often it is sent.
  Future<Json?> send(Draft draft) async {
    final api = ref.read(apiProvider);
    if (progress.containsKey(draft.id)) return null;
    void show(double value) {
      progress[draft.id] = value;
      state = AsyncData([...?state.value]);
    }

    show(0);
    try {
      final result = draft.isDocument
          ? await api.upload(draft.path, {for (final e in draft.fields.entries) e.key: '${e.value}', 'idempotency_key': draft.id}, await _vault.files(draft), onProgress: show)
          : await api.post(draft.path, {...draft.fields, 'idempotency_key': draft.id});
      await _vault.remove(draft);
      return result;
    } on OfflineError {
      return null;
    } on ApiError catch (e) {
      // A busy or signed-out server is not a refusal, so the draft keeps waiting.
      if (e.status >= 500 || e.status == 429 || e.status == 401) return null;
      draft.problem = e.toString();
      if (await _exists(draft)) await _vault.save(draft);
      return null;
    } finally {
      progress.remove(draft.id);
      await _reload();
    }
  }

  Future<bool> _exists(Draft d) async => (await _vault.list(d.owner)).any((x) => x.id == d.id);

  /// Tries everything that has not been refused by the server.
  Future<void> sendWaiting() async {
    if (_busy) return;
    _busy = true;
    try {
      for (final draft in [...?state.value]) {
        if (draft.problem.isEmpty) await send(draft);
        if (ref.read(offlineProvider)) break;
      }
    } finally {
      _busy = false;
    }
  }

  Future<void> remove(Draft draft) async {
    await _vault.remove(draft);
    await _reload();
  }
}

final draftsProvider = AsyncNotifierProvider<DraftsNotifier, List<Draft>>(DraftsNotifier.new);
