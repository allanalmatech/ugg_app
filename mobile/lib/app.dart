import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:material_ui/material_ui.dart';

import 'core/state.dart';
import 'screens/account.dart';
import 'screens/home.dart';
import 'widgets.dart';

const green = Color(0xFF14432D);
const gold = Color(0xFFD9B44A);
const paper = Color(0xFFF8F5EE);

ThemeData theme() {
  final scheme = ColorScheme.fromSeed(seedColor: green, primary: green, secondary: const Color(0xFF7A5C12), surface: paper);
  return ThemeData(
    colorScheme: scheme,
    scaffoldBackgroundColor: paper,
    appBarTheme: const AppBarTheme(backgroundColor: green, foregroundColor: Colors.white),
    cardTheme: CardThemeData(color: Colors.white, elevation: 0, margin: const EdgeInsets.symmetric(vertical: 6), shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(8), side: const BorderSide(color: Color(0xFFDDD8CB)))),
    filledButtonTheme: FilledButtonThemeData(style: FilledButton.styleFrom(minimumSize: const Size(64, 48))),
    outlinedButtonTheme: OutlinedButtonThemeData(style: OutlinedButton.styleFrom(minimumSize: const Size(64, 48))),
    inputDecorationTheme: const InputDecorationTheme(border: OutlineInputBorder(), filled: true, fillColor: Colors.white),
  );
}

class UggApp extends ConsumerStatefulWidget {
  const UggApp({super.key});
  @override
  ConsumerState<UggApp> createState() => _UggAppState();
}

class _UggAppState extends ConsumerState<UggApp> with WidgetsBindingObserver {
  final _navigator = GlobalKey<NavigatorState>();

  @override
  void initState() {
    super.initState();
    WidgetsBinding.instance.addObserver(this);
  }

  @override
  void dispose() {
    WidgetsBinding.instance.removeObserver(this);
    super.dispose();
  }

  @override
  void didChangeAppLifecycleState(AppLifecycleState state) {
    if (state == AppLifecycleState.resumed && ref.read(sessionProvider).value != null) ref.read(draftsProvider.notifier).sendWaiting();
  }

  @override
  Widget build(BuildContext context) {
    // Nothing of the last person's stays on screen after sign-out.
    ref.listen(sessionProvider.select((s) => s.value?.user.id), (before, after) => _navigator.currentState?.popUntil((r) => r.isFirst));
    final session = ref.watch(sessionProvider);
    return MaterialApp(
      title: 'UGG',
      debugShowCheckedModeBanner: false,
      theme: theme(),
      navigatorKey: _navigator,
      home: switch (session) {
        AsyncData(:final value) when value == null => const LoginScreen(),
        AsyncData(:final value) when value!.definitions == null => const PasswordScreen(first: true),
        AsyncData() => const HomeScreen(),
        AsyncError(:final error) => Scaffold(
            body: SafeArea(child: Problem(error, onRetry: () => ref.invalidate(sessionProvider), extra: TextButton(onPressed: () => signOut(context, ref), child: const Text('Sign out'))))),
        _ => const Scaffold(body: Center(child: CircularProgressIndicator())),
      },
    );
  }
}
