import 'dart:async';
import 'dart:convert';
import 'dart:io';
import 'dart:typed_data';

import 'package:http/http.dart' as http;

import 'models.dart';
import 'store.dart';

/// The server answered with a problem it explained.
class ApiError implements Exception {
  ApiError(this.status, this.code, this.message, [this.fields = const {}]);
  final int status;
  final String code, message;
  final Map<String, String> fields;
  @override
  String toString() => {message, ...fields.values}.join(' ');
}

/// The server could not be reached.
class OfflineError implements Exception {
  @override
  String toString() => 'No connection to the server. Check the network and try again.';
}

class UploadFile {
  const UploadFile(this.name, this.bytes);
  final String name;
  final Uint8List bytes;
}

/// Talks to /api/v1. Keeps the tokens in secure storage and renews them when they run out.
class Api {
  Api(this.client, this.store, String base) : base = '${base.replaceFirst(RegExp(r'/+$'), '')}/api/v1';
  final http.Client client;
  final SecretStore store;
  final String base;

  /// Called when the server no longer accepts this device.
  void Function() onSignedOut = () {};
  void Function(bool offline) onNetwork = (_) {};

  Future<void>? _refreshing;
  static const _wait = Duration(seconds: 30);

  Future<Json> get(String path) async {
    for (var attempt = 0; ; attempt++) {
      try {
        return await _json('GET', path);
      } on OfflineError {
        if (attempt == 2) rethrow;
        await Future<void>.delayed(Duration(milliseconds: 400 * (1 << attempt)));
      }
    }
  }

  Future<Json> post(String path, [Json body = const {}]) => _json('POST', path, body);
  Future<Json> patch(String path, Json body) => _json('PATCH', path, body);

  Future<Uint8List> bytes(String path) async => (await _send((token) => http.Request('GET', Uri.parse('$base$path'))..headers.addAll(_headers(token)))).bodyBytes;

  Future<Json> upload(String path, Map<String, String> fields, List<UploadFile> files, {void Function(double)? onProgress}) async {
    final response = await _send((token) {
      final request = _ProgressRequest('POST', Uri.parse('$base$path'), onProgress)
        ..headers.addAll(_headers(token))
        ..fields.addAll(fields);
      for (final (i, f) in files.indexed) {
        request.files.add(http.MultipartFile.fromBytes('files[$i]', f.bytes, filename: f.name));
      }
      return request;
    }, wait: const Duration(minutes: 10));
    return _data(response);
  }

  Future<Json> signIn(String login, String password) async {
    final data = await _json('POST', '/auth/login', {'login_identifier': login, 'password': password, 'device_label': 'Android phone'}, false);
    await _keep(data);
    return data;
  }

  Future<Json> changePassword(String current, String replacement) async {
    final data = await _json('POST', '/auth/password', {'current_password': current, 'new_password': replacement, 'device_label': 'Android phone'});
    await _keep(data);
    return data;
  }

  Map<String, String> _headers(String? token) => {'Accept': 'application/json', if (token != null) 'Authorization': 'Bearer $token'};

  Future<void> _keep(Json tokens) async {
    await store.write('access', tokens['access_token'] as String);
    await store.write('refresh', tokens['refresh_token'] as String);
  }

  Future<Json> _json(String method, String path, [Json? body, bool signedIn = true]) async {
    return _data(await _send((token) {
      final request = http.Request(method, Uri.parse('$base$path'))..headers.addAll(_headers(token));
      if (body != null) {
        request.headers['Content-Type'] = 'application/json';
        request.body = jsonEncode(body);
      }
      return request;
    }, signedIn: signedIn));
  }

  Json _data(http.Response response) {
    final data = (jsonDecode(utf8.decode(response.bodyBytes)) as Map)['data'];
    return data is Map ? data.cast<String, dynamic>() : {};
  }

  Future<http.Response> _send(http.BaseRequest Function(String? token) build, {bool signedIn = true, Duration wait = _wait}) async {
    final token = signedIn ? await store.read('access') : null;
    try {
      return await _once(build(token), wait);
    } on ApiError catch (e) {
      if (!signedIn || e.status != 401) rethrow;
    }
    // Another request may have renewed the tokens in the meantime.
    if (await store.read('access') == token) {
      await (_refreshing ??= _refresh().whenComplete(() => _refreshing = null));
    }
    return _once(build(await store.read('access')), wait);
  }

  Future<void> _refresh() async {
    final token = await store.read('refresh');
    try {
      if (token == null) throw ApiError(401, 'UNAUTHENTICATED', 'Sign in again.');
      await _keep(await _json('POST', '/auth/refresh', {'refresh_token': token}, false));
    } on ApiError catch (e) {
      if (e.status == 401) {
        await store.delete('access');
        await store.delete('refresh');
        onSignedOut();
      }
      rethrow;
    }
  }

  Future<http.Response> _once(http.BaseRequest request, Duration wait) async {
    final http.Response response;
    try {
      response = await http.Response.fromStream(await client.send(request).timeout(wait)).timeout(wait);
    } on SocketException {
      onNetwork(true);
      throw OfflineError();
    } on http.ClientException {
      onNetwork(true);
      throw OfflineError();
    } on TimeoutException {
      onNetwork(true);
      throw OfflineError();
    } on HandshakeException {
      onNetwork(true);
      throw OfflineError();
    }
    onNetwork(false);
    if (response.statusCode < 400) return response;
    Map error = const {};
    try {
      error = (jsonDecode(utf8.decode(response.bodyBytes)) as Map)['error'] as Map;
    } catch (_) {
      // Not from our server, for example a proxy page.
    }
    throw ApiError(response.statusCode, '${error['code'] ?? 'SERVER_ERROR'}', '${error['message'] ?? 'The server did not answer properly. Try again later.'}', {for (final e in (error['fields'] as Map? ?? {}).entries) '${e.key}': '${e.value}'});
  }
}

class _ProgressRequest extends http.MultipartRequest {
  _ProgressRequest(super.method, super.url, this.onProgress);
  final void Function(double)? onProgress;

  @override
  http.ByteStream finalize() {
    final total = contentLength;
    var sent = 0;
    return http.ByteStream(super.finalize().map((chunk) {
      sent += chunk.length;
      onProgress?.call(sent / total);
      return chunk;
    }));
  }
}
