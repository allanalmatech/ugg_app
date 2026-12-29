import 'dart:convert';
import 'dart:io';

import 'package:flutter/widgets.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:http/http.dart' as http;
import 'package:ugg/app.dart';
import 'package:ugg/core/drafts.dart';
import 'package:ugg/core/state.dart';
import 'package:ugg/core/store.dart';

class MemorySecrets implements SecretStore {
  final Map<String, String> values = {};
  @override
  Future<String?> read(String key) async => values[key];
  @override
  Future<void> write(String key, String value) async => values[key] = value;
  @override
  Future<void> delete(String key) async => values.remove(key);
  @override
  Future<void> clear() async => values.clear();
}

http.Response answer(Object? data, [int status = 200]) => http.Response(jsonEncode({'data': data}), status, headers: {'content-type': 'application/json; charset=utf-8'});
http.Response refusal(int status, String code, String message, [Map<String, String> fields = const {}]) =>
    http.Response(jsonEncode({'error': {'code': code, 'message': message, 'fields': fields}}), status, headers: {'content-type': 'application/json; charset=utf-8'});

/// Real file and network work needs real time, which widget tests do not have by themselves.
Future<void> settle(WidgetTester tester, {int rounds = 12}) async {
  for (var i = 0; i < rounds; i++) {
    await tester.runAsync(() => Future<void>.delayed(const Duration(milliseconds: 40)));
    await tester.pump(const Duration(milliseconds: 100));
  }
}

Widget appWith(http.Client client, MemorySecrets secrets, Directory folder, {String base = 'https://ugg.test'}) => ProviderScope(
      overrides: [
        secretsProvider.overrideWithValue(secrets),
        httpProvider.overrideWithValue(client),
        baseProvider.overrideWithValue(base),
        vaultProvider.overrideWithValue(DraftVault(folder, secrets)),
      ],
      child: const UggApp(),
    );
