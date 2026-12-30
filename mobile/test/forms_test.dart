import 'dart:convert';
import 'dart:io';

import 'package:flutter_test/flutter_test.dart';
import 'package:http/http.dart' as http;
import 'package:http/testing.dart';
import 'package:material_ui/material_ui.dart';

import 'helpers.dart';

const fields = [
  {'name': 'title', 'label': 'Title', 'type': 'text', 'required': true},
  {'name': 'venue', 'label': 'Venue', 'type': 'text'},
];
Map<String, Object?> kind(String type, String path, String label, String plural) =>
    {'type': type, 'path': path, 'label': label, 'plural': plural, 'section': 'meetings', 'intro': '', 'workflow': true, 'can_add': true, 'searchable': true, 'columns': ['venue'], 'fields': fields, 'lines': []};

/// A small stand-in for the server.
class Server {
  bool online = true;
  Map<String, Object?> meeting = {'id': 'm1', 'title': 'January', 'venue': 'Hall', 'row_version': 1, 'status': 'draft', 'actions': ['edit', 'submit'], 'lines': {}, 'documents': [], 'history': []};
  final saved = <Map<String, Object?>>[];

  Future<http.Response> handle(http.Request r) async {
    if (!online) throw http.ClientException('lost');
    final path = r.url.path.replaceFirst('/api/v1', '');
    final user = {'id': 'u1', 'name': 'Test Person', 'must_change_password': false, 'member': null, 'permissions': ['documents.upload']};
    if (path == '/auth/login') return answer({'access_token': 'a', 'refresh_token': 'r', 'user': user});
    if (path == '/auth/logout') return answer({});
    if (path == '/definitions') {
      return answer({
        'items': [kind('meeting', 'meetings', 'Meeting', 'Meetings'), kind('receipt', 'receipts', 'Receipt', 'Receipts')],
        'statuses': {'draft': 'Draft'},
        'document_categories': {'minutes': 'Minutes'},
        'document_visibility': {'officers': 'Officers', 'member': 'One member'},
        'document_visibility_choices': ['officers'],
        'ocr_states': {},
      });
    }
    if (path == '/dashboard') return answer({'review_queue': [], 'next_usual_sitting': {'starts_at': '2026-01-08T15:00:00Z'}});
    if (path.startsWith('/forms/')) return answer({'fields': fields, 'lines': [], 'suggested': {}});
    if (path == '/meetings' || path == '/receipts') {
      if (r.method == 'POST') {
        saved.add((jsonDecode(r.body) as Map).cast());
        return answer({'id': 'new'}, 201);
      }
      return answer({'items': [meeting], 'page': 1, 'pages': 1, 'total': 1});
    }
    if (path == '/meetings/m1') {
      if (r.method == 'PATCH') {
        final body = (jsonDecode(r.body) as Map).cast<String, Object?>();
        if (body['row_version'] != meeting['row_version']) return refusal(409, 'CONFLICT', 'Someone else changed this.');
        meeting = {...meeting, 'title': body['title'], 'venue': body['venue'], 'row_version': (meeting['row_version'] as int) + 1};
      }
      return answer(meeting);
    }
    return refusal(404, 'NOT_FOUND', 'Not here: $path');
  }
}

void main() {
  late Directory folder;
  late Server server;
  late MemorySecrets secrets;
  setUp(() {
    folder = Directory.systemTemp.createTempSync('ugg');
    server = Server();
    secrets = MemorySecrets();
  });
  tearDown(() => folder.existsSync() ? folder.deleteSync(recursive: true) : null);

  Future<void> signIn(WidgetTester tester) async {
    tester.view.physicalSize = const Size(1080, 2400);
    tester.view.devicePixelRatio = 3;
    addTearDown(tester.view.reset);
    await tester.pumpWidget(appWith(MockClient(server.handle), secrets, folder));
    await settle(tester);
    await tester.enterText(find.byKey(const Key('login')), 'x');
    await tester.enterText(find.byKey(const Key('password')), 'y');
    await tester.tap(find.text('Sign in'));
    await settle(tester);
    expect(find.text('Next usual sitting'), findsOneWidget);
  }

  Future<void> tap(WidgetTester tester, Finder f) async {
    await tester.tap(f.last);
    await settle(tester);
  }

  testWidgets('a conflict shows both versions and keeps only what the person chose', (tester) async {
    await signIn(tester);
    await tap(tester, find.text('Meetings'));
    await tap(tester, find.text('January'));
    await tap(tester, find.text('Change'));
    await tester.enterText(find.widgetWithText(TextFormField, 'January'), 'My title');
    await tester.enterText(find.widgetWithText(TextFormField, 'Hall'), 'My venue');
    server.meeting = {...server.meeting, 'title': 'Their title', 'venue': 'Their venue', 'row_version': 2};
    await tap(tester, find.text('Save'));
    for (final t in ['Their title', 'My title', 'Their venue', 'My venue']) {
      expect(find.text(t), findsWidgets);
    }
    await tap(tester, find.text('My venue'));
    await tap(tester, find.text('Use these'));
    expect(server.meeting['venue'], 'Their venue', reason: 'nothing is saved until the person saves again');
    await tap(tester, find.text('Save'));
    expect(server.meeting['title'], 'Their title');
    expect(server.meeting['venue'], 'My venue');
  });

  testWidgets('a meeting written offline waits on the phone and is sent once', (tester) async {
    await signIn(tester);
    await tap(tester, find.text('Meetings'));
    await tap(tester, find.text('Add meeting'));
    await tester.enterText(find.byType(TextFormField).first, 'Offline meeting');
    server.online = false;
    await tap(tester, find.text('Save'));
    await settle(tester, rounds: 30);
    expect(find.textContaining('Kept on this phone only'), findsOneWidget);
    await tester.pump(const Duration(seconds: 5));
    await settle(tester);
    await tap(tester, find.text('Drafts'));
    expect(find.text('Meeting: Offline meeting'), findsOneWidget);
    expect(find.text('Not sent yet'), findsOneWidget);
    server.online = true;
    await tap(tester, find.text('Send now'));
    await settle(tester, rounds: 30);
    expect(server.saved.single['title'], 'Offline meeting');
    expect('${server.saved.single['idempotency_key']}', hasLength(32));
    expect(find.text('Nothing is waiting.'), findsOneWidget);
  });

  testWidgets('a money record is never kept offline', (tester) async {
    await signIn(tester);
    await tap(tester, find.text('More'));
    await tap(tester, find.text('Meetings').first);
    await tap(tester, find.text('Receipts'));
    await tap(tester, find.text('Add receipt'));
    await tester.enterText(find.byType(TextFormField).first, 'Receipt');
    server.online = false;
    await tap(tester, find.text('Save'));
    expect(find.textContaining('Nothing was saved'), findsOneWidget);
    expect(folder.listSync(), isEmpty);
  });

  testWidgets('sign-out clears the phone', (tester) async {
    await signIn(tester);
    await tap(tester, find.text('More'));
    await tap(tester, find.text('Sign out'));
    expect(find.text('Sign in'), findsOneWidget);
    expect(secrets.values, isEmpty);
  });
}
