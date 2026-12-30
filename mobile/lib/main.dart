import 'dart:io';

import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:material_ui/material_ui.dart';
import 'package:path_provider/path_provider.dart';

import 'app.dart';
import 'core/drafts.dart';
import 'core/state.dart';
import 'core/store.dart';

Future<void> main() async {
  WidgetsFlutterBinding.ensureInitialized();
  if (apiBase.isEmpty || (appEnvironment != 'development' && !apiBase.startsWith('https://'))) {
    runApp(const MaterialApp(home: Scaffold(body: Center(child: Padding(padding: EdgeInsets.all(24), child: Text('This copy of the app was built without a secure server address.'))))));
    return;
  }
  final folder = await getApplicationSupportDirectory();
  final secrets = KeystoreSecrets();
  runApp(ProviderScope(
    overrides: [secretsProvider.overrideWithValue(secrets), vaultProvider.overrideWithValue(DraftVault(Directory('${folder.path}/drafts'), secrets))],
    child: const UggApp(),
  ));
}
