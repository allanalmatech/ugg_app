import 'dart:convert';
import 'dart:io';
import 'dart:isolate';
import 'dart:math';
import 'dart:typed_data';

import 'package:cryptography/cryptography.dart';

import 'api.dart';
import 'models.dart';
import 'store.dart';

String newKey() {
  final random = Random.secure();
  return List.generate(32, (_) => random.nextInt(16).toRadixString(16)).join();
}

/// Work that exists only on this phone until the server confirms it.
class Draft {
  Draft({required this.id, required this.owner, required this.title, required this.path, required this.fields, required this.files, required this.createdAt, this.problem = ''});
  Draft.fromJson(Json j)
      : id = j['id'] as String,
        owner = j['owner'] as String,
        title = j['title'] as String,
        path = j['path'] as String,
        fields = (j['fields'] as Map).cast<String, dynamic>(),
        files = (j['files'] as List).cast<String>(),
        createdAt = j['created_at'] as String,
        problem = j['problem'] as String;

  /// Also the idempotency key, so sending twice saves once.
  final String id;
  final String owner, title, path, createdAt;
  final Json fields;

  /// Names of the pages of a document. Empty for a record.
  final List<String> files;
  String problem;
  bool get isDocument => path == '/documents';
  Json toJson() => {'id': id, 'owner': owner, 'title': title, 'path': path, 'fields': fields, 'files': files, 'created_at': createdAt, 'problem': problem};
}

/// Keeps drafts encrypted (AES-256-GCM). The key lives in the Keystore and is destroyed at sign-out.
class DraftVault {
  DraftVault(this.directory, this.store);
  final Directory directory;
  final SecretStore store;

  Future<List<int>> _key() async {
    final saved = await store.read('draft_key');
    if (saved != null) return base64Decode(saved);
    final random = Random.secure();
    final key = List.generate(32, (_) => random.nextInt(256));
    await store.write('draft_key', base64Encode(key));
    return key;
  }

  static Future<Uint8List> _seal(List<int> key, Uint8List plain) => Isolate.run(() async => (await AesGcm.with256bits().encrypt(plain, secretKey: SecretKey(key))).concatenation());
  static Future<Uint8List> _open(List<int> key, Uint8List sealed) =>
      Isolate.run(() async => Uint8List.fromList(await AesGcm.with256bits().decrypt(SecretBox.fromConcatenation(sealed, nonceLength: 12, macLength: 16), secretKey: SecretKey(key))));

  File _file(String name) => File('${directory.path}/$name');

  Future<void> _write(String name, Uint8List bytes) async {
    await directory.create(recursive: true);
    final part = _file('$name.part');
    await part.writeAsBytes(await _seal(await _key(), bytes), flush: true);
    await part.rename(_file(name).path);
  }

  Future<void> save(Draft draft, [List<UploadFile> files = const []]) async {
    for (final (i, f) in files.indexed) {
      await _write('${draft.id}-$i.page', f.bytes);
    }
    await _write('${draft.id}.draft', utf8.encode(jsonEncode(draft.toJson())));
  }

  Future<List<UploadFile>> files(Draft draft) async => [for (final (i, name) in draft.files.indexed) UploadFile(name, await _open(await _key(), await _file('${draft.id}-$i.page').readAsBytes()))];

  /// Drafts of this person. Anyone else's are removed, because the phone changed hands.
  Future<List<Draft>> list(String owner) async {
    if (!await directory.exists()) return [];
    final drafts = <Draft>[];
    await for (final f in directory.list()) {
      if (f is! File || !f.path.endsWith('.draft')) continue;
      try {
        final draft = Draft.fromJson(jsonDecode(utf8.decode(await _open(await _key(), await f.readAsBytes()))) as Json);
        draft.owner == owner ? drafts.add(draft) : await remove(draft);
      } on SecretBoxAuthenticationError {
        await f.delete(); // Its key is gone, so nobody can read it any more.
      }
    }
    return drafts..sort((a, b) => a.createdAt.compareTo(b.createdAt));
  }

  Future<void> remove(Draft draft) async {
    for (final name in ['${draft.id}.draft', for (var i = 0; i < draft.files.length; i++) '${draft.id}-$i.page']) {
      final f = _file(name);
      if (await f.exists()) await f.delete();
    }
  }

  Future<void> clear() async {
    if (await directory.exists()) await directory.delete(recursive: true);
    await store.delete('draft_key');
  }
}
