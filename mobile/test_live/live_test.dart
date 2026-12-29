// Opens the main screens against a real server filled by web/cli/demo-data.php. See docs/testing.md.
// flutter test test_live --dart-define=LIVE_URL=http://127.0.0.1:8200 --dart-define=LIVE_PASSWORD=... [--update-goldens]
import 'dart:io';

import 'package:flutter/services.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:http/io_client.dart';
import 'package:material_ui/material_ui.dart';
import 'package:ugg/core/api.dart';

import '../test/helpers.dart';

const url = String.fromEnvironment('LIVE_URL'), password = String.fromEnvironment('LIVE_PASSWORD');

Future<void> loadFonts() async {
  final cache = '${File(Platform.resolvedExecutable).parent.parent.parent.path}/material_fonts';
  final folder = Directory(cache).existsSync() ? cache : const String.fromEnvironment('FONTS');
  for (final (family, files) in [('Roboto', ['Roboto-Regular.ttf', 'Roboto-Medium.ttf', 'Roboto-Bold.ttf']), ('MaterialIcons', ['MaterialIcons-Regular.otf'])]) {
    final loader = FontLoader(family);
    for (final f in files) {
      loader.addFont(File('$folder/$f').readAsBytes().then((b) => ByteData.sublistView(b)));
    }
    await loader.load();
  }
}

void main() {
  late Directory folder;
  setUpAll(loadFonts);
  setUp(() => folder = Directory.systemTemp.createTempSync('ugg'));
  tearDown(() => folder.existsSync() ? folder.deleteSync(recursive: true) : null);

  Future<void> start(WidgetTester tester, String who, {double scale = 1}) async {
    HttpOverrides.global = null;
    tester.view.physicalSize = const Size(1080, 2280);
    tester.view.devicePixelRatio = 3;
    tester.platformDispatcher.textScaleFactorTestValue = scale;
    addTearDown(tester.view.reset);
    addTearDown(tester.platformDispatcher.clearAllTestValues);
    await tester.pumpWidget(appWith(IOClient(), MemorySecrets(), folder, base: url));
    await settle(tester);
    await tester.enterText(find.byKey(const Key('login')), who);
    await tester.enterText(find.byKey(const Key('password')), password);
    await tester.tap(find.text('Sign in'));
    await settle(tester, rounds: 40);
  }

  Future<void> tap(WidgetTester tester, Finder f) async {
    await tester.ensureVisible(f.last);
    await tester.tap(f.last);
    await settle(tester, rounds: 20);
    expect(tester.takeException(), isNull);
  }

  Future<void> shot(String name) => expectLater(find.byType(MaterialApp), matchesGoldenFile('shots/$name.png'));

  testWidgets('treasurer reads every kind of record', (tester) async {
    await start(tester, 'demo.treasurer');
    await shot('overview');
    await tap(tester, find.byIcon(Icons.menu));
    await shot('more');
    tester.view.physicalSize = const Size(1080, 12000); // Everything is built, so it can be counted.
    await settle(tester);
    final sections = find.byType(ExpansionTile).evaluate().length;
    var opened = 0;
    for (var s = 0; s < sections; s++) {
      final tile = find.byType(ExpansionTile).at(s);
      await tap(tester, find.descendant(of: tile, matching: find.byType(ListTile)).first);
      final kinds = find.descendant(of: tile, matching: find.byType(ListTile)).evaluate().length;
      for (var k = 1; k < kinds; k++) {
        await tap(tester, find.descendant(of: find.byType(ExpansionTile).at(s), matching: find.byType(ListTile)).at(k));
        expect(find.text('Try again'), findsNothing);
        final cards = find.descendant(of: find.byType(Card), matching: find.byType(ListTile));
        if (cards.evaluate().isNotEmpty) {
          await tester.tap(cards.first);
          await settle(tester, rounds: 20);
          expect(tester.takeException(), isNull);
          expect(find.text('Try again'), findsNothing);
          opened++;
          await tester.pageBack();
          await settle(tester, rounds: 6);
        }
        await tester.pageBack();
        await settle(tester, rounds: 6);
      }
      await tap(tester, find.descendant(of: find.byType(ExpansionTile).at(s), matching: find.byType(ListTile)).first);
    }
    tester.view.physicalSize = const Size(1080, 2280);
    await settle(tester);
    debugPrint('Opened $opened kinds of record');
    expect(opened, greaterThan(10));
  }, timeout: const Timeout(Duration(minutes: 6)));

  testWidgets('treasurer reads a report and a document', (tester) async {
    await start(tester, 'demo.treasurer');
    await tap(tester, find.byIcon(Icons.menu));
    await tap(tester, find.text('Reports'));
    await tap(tester, find.text('Member register'));
    await shot('report');
    await tester.pageBack();
    await settle(tester);
    await tester.pageBack();
    await settle(tester);
    await tap(tester, find.text('Documents'));
    await shot('documents');
    await tap(tester, find.text('Unit trust statement'));
    await settle(tester, rounds: 20);
    await shot('document');
  }, timeout: const Timeout(Duration(minutes: 6)));

  testWidgets('secretary writes a meeting and sends a note', (tester) async {
    await start(tester, 'demo.secretary');
    await tap(tester, find.text('Meetings'));
    await tap(tester, find.text('Add meeting'));
    await shot('meeting_form');
    await tester.pageBack();
    await settle(tester);
    await tap(tester, find.text('Drafts'));
    await tap(tester, find.text('Write a note'));
    final title = 'Phone note ${DateTime.now().millisecondsSinceEpoch}';
    await tester.enterText(find.byKey(const Key('title')), title);
    await tester.enterText(find.byKey(const Key('text')), 'Written during a test. $title');
    await tap(tester, find.text('Send'));
    await settle(tester, rounds: 40);
    expect(find.textContaining('Saved on the server'), findsOneWidget);
    expect(find.text('Nothing is waiting.'), findsOneWidget);
  }, timeout: const Timeout(Duration(minutes: 2)));

  testWidgets('member with large text sees only their own record', (tester) async {
    await start(tester, 'demo.member', scale: 1.6);
    expect(tester.takeException(), isNull);
    expect(find.text('Your record'), findsOneWidget);
    expect(find.text('Money held'), findsNothing);
    expect(find.text('Drafts'), findsNothing);
    await shot('member_large_text');
  }, timeout: const Timeout(Duration(minutes: 2)));

  test('a repeated upload is saved once and shows progress', () async {
    HttpOverrides.global = null;
    final api = Api(IOClient(), MemorySecrets(), url);
    await api.signIn('demo.secretary', password);
    final text = Uint8List.fromList('Repeat ${DateTime.now().microsecondsSinceEpoch}\n'.codeUnits);
    final key = 'k${DateTime.now().microsecondsSinceEpoch}aaaaaaaaaaaaaaaa';
    var progress = 0.0;
    Future<Map<String, dynamic>> send() => api.upload('/documents', {'title': 'Repeat', 'category': 'minutes', 'visibility': 'officers', 'idempotency_key': key, 'source_quality': 'unverified'}, [UploadFile('note.txt', text)], onProgress: (p) => progress = p);
    final first = await send(), second = await send();
    expect(second['id'], first['id']);
    expect(progress, 1);
  });
}
