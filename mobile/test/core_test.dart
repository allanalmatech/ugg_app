import 'dart:convert';
import 'dart:io';
import 'dart:typed_data';

import 'package:flutter_test/flutter_test.dart';
import 'package:http/http.dart' as http;
import 'package:http/testing.dart';
import 'package:ugg/core/api.dart';
import 'package:ugg/core/drafts.dart';
import 'package:ugg/core/models.dart';

import 'helpers.dart';

void main() {
  test('money is shown as the server wrote it, without rounding', () {
    expect(money('1739007.27'), '1,739,007.27');
    expect(money('12345678901234.05'), '12,345,678,901,234.05');
    expect(money('-330000.00'), contains('330,000'));
  });

  test('several requests renew an ended session once', () async {
    final secrets = MemorySecrets()..values.addAll({'access': 'old', 'refresh': 'r1'});
    var renewals = 0;
    final api = Api(MockClient((r) async {
      if (r.url.path.endsWith('/auth/refresh')) {
        renewals++;
        expect(jsonDecode(r.body)['refresh_token'], 'r1');
        return answer({'access_token': 'new', 'refresh_token': 'r2'});
      }
      return r.headers['Authorization'] == 'Bearer new' ? answer({'ok': true}) : refusal(401, 'UNAUTHENTICATED', 'Sign in.');
    }), secrets, 'https://ugg.test/');
    final all = await Future.wait([for (var i = 0; i < 5; i++) api.get('/x')]);
    expect(all.every((r) => r['ok'] == true), isTrue);
    expect(renewals, 1);
    expect(secrets.values['refresh'], 'r2');
  });

  test('a refused renewal removes the tokens', () async {
    final secrets = MemorySecrets()..values.addAll({'access': 'old', 'refresh': 'r1'});
    var signedOut = false;
    final api = Api(MockClient((_) async => refusal(401, 'UNAUTHENTICATED', 'Sign in.')), secrets, 'https://ugg.test')..onSignedOut = () => signedOut = true;
    await expectLater(api.get('/x'), throwsA(isA<ApiError>()));
    expect(signedOut, isTrue);
    expect(secrets.values, isEmpty);
  });

  test('reading is tried again after a lost connection, saving is not', () async {
    var calls = 0;
    final api = Api(MockClient((_) async => ++calls < 3 ? throw http.ClientException('lost') : answer({'ok': true})), MemorySecrets(), 'https://ugg.test');
    expect((await api.get('/x'))['ok'], isTrue);
    calls = 0;
    await expectLater(api.post('/x'), throwsA(isA<OfflineError>()));
    expect(calls, 1);
  });

  group('drafts', () {
    late Directory folder;
    late MemorySecrets secrets;
    late DraftVault vault;
    setUp(() {
      folder = Directory.systemTemp.createTempSync('ugg');
      secrets = MemorySecrets();
      vault = DraftVault(folder, secrets);
    });
    tearDown(() => folder.existsSync() ? folder.deleteSync(recursive: true) : null);
    Draft make(String owner) => Draft(id: newKey(), owner: owner, title: 'Secret minutes', path: '/documents', fields: {'title': 'Secret minutes'}, files: ['page-1.jpg'], createdAt: '2026-01-01T00:00:00Z');

    test('are unreadable on the phone and come back whole', () async {
      final draft = make('a');
      final page = Uint8List.fromList(utf8.encode('Secret page' * 100));
      await vault.save(draft, [UploadFile('page-1.jpg', page)]);
      for (final f in folder.listSync().whereType<File>()) {
        expect(latin1.decode(f.readAsBytesSync()), isNot(contains('Secret')));
      }
      final back = (await vault.list('a')).single;
      expect(back.title, 'Secret minutes');
      expect((await vault.files(back)).single.bytes, page);
    });

    test('of one person are removed when another signs in', () async {
      await vault.save(make('a'), [UploadFile('page-1.jpg', Uint8List(3))]);
      expect(await vault.list('b'), isEmpty);
      expect(folder.listSync(), isEmpty);
    });

    test('and their key are gone after sign-out', () async {
      await vault.save(make('a'), [UploadFile('page-1.jpg', Uint8List(3))]);
      await vault.clear();
      expect(folder.existsSync(), isFalse);
      expect(secrets.values, isEmpty);
    });
  });
}
