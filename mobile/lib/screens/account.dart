import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:material_ui/material_ui.dart';

import '../core/state.dart';
import '../widgets.dart';

/// Clears tokens and drafts from the phone, after a warning when unsent work would be lost.
Future<void> signOut(BuildContext context, WidgetRef ref) async {
  final waiting = ref.read(draftsProvider).value?.length ?? 0;
  if (waiting > 0 && !await confirm(context, 'Sign out?', '$waiting draft${waiting == 1 ? ' has' : 's have'} not reached the server and will be deleted from this phone.', 'Delete and sign out')) return;
  await ref.read(sessionProvider.notifier).signOut();
}

class LoginScreen extends ConsumerStatefulWidget {
  const LoginScreen({super.key});
  @override
  ConsumerState<LoginScreen> createState() => _LoginScreenState();
}

class _LoginScreenState extends ConsumerState<LoginScreen> {
  final _login = TextEditingController();
  final _password = TextEditingController();
  Object? _error;
  bool _busy = false, _shown = false;

  @override
  void dispose() {
    _login.dispose();
    _password.dispose();
    super.dispose();
  }

  Future<void> _submit() async {
    setState(() { _busy = true; _error = null; });
    try {
      await ref.read(sessionProvider.notifier).signIn(_login.text.trim(), _password.text);
    } catch (e) {
      if (mounted) setState(() { _busy = false; _error = e; });
    }
  }

  @override
  Widget build(BuildContext context) => Scaffold(
        body: SafeArea(
          child: Center(
            child: SingleChildScrollView(
              padding: const EdgeInsets.all(24),
              child: AutofillGroup(
                child: Column(crossAxisAlignment: CrossAxisAlignment.stretch, children: [
                  Text('Unity Growth Group', textAlign: TextAlign.center, style: Theme.of(context).textTheme.headlineSmall),
                  const SizedBox(height: 4),
                  const Text('Records only. No money moves through this app.', textAlign: TextAlign.center),
                  if (appEnvironment != 'production') const Padding(padding: EdgeInsets.only(top: 8), child: Center(child: StatusTag('Test version', warn: true))),
                  const SizedBox(height: 24),
                  TextField(key: const Key('login'), controller: _login, autofillHints: const [AutofillHints.username], autocorrect: false, textInputAction: TextInputAction.next, decoration: const InputDecoration(labelText: 'Sign-in name')),
                  const SizedBox(height: 12),
                  TextField(
                    key: const Key('password'),
                    controller: _password,
                    obscureText: !_shown,
                    autofillHints: const [AutofillHints.password],
                    onSubmitted: (_) => _submit(),
                    decoration: InputDecoration(labelText: 'Password', suffixIcon: IconButton(tooltip: _shown ? 'Hide password' : 'Show password', icon: Icon(_shown ? Icons.visibility_off : Icons.visibility), onPressed: () => setState(() => _shown = !_shown))),
                  ),
                  if (_error != null) Padding(padding: const EdgeInsets.only(top: 12), child: Text('$_error', style: TextStyle(color: Theme.of(context).colorScheme.error))),
                  const SizedBox(height: 16),
                  FilledButton(onPressed: _busy ? null : _submit, child: Text(_busy ? 'Signing in…' : 'Sign in')),
                ]),
              ),
            ),
          ),
        ),
      );
}

class PasswordScreen extends ConsumerStatefulWidget {
  const PasswordScreen({super.key, this.first = false});

  /// True when a temporary password must be replaced before anything else.
  final bool first;
  @override
  ConsumerState<PasswordScreen> createState() => _PasswordScreenState();
}

class _PasswordScreenState extends ConsumerState<PasswordScreen> {
  final _current = TextEditingController(), _new = TextEditingController(), _again = TextEditingController();
  Object? _error;
  bool _busy = false;

  @override
  void dispose() {
    for (final c in [_current, _new, _again]) {
      c.dispose();
    }
    super.dispose();
  }

  Future<void> _submit() async {
    if (_new.text != _again.text) return setState(() => _error = 'The two new passwords are different.');
    setState(() { _busy = true; _error = null; });
    try {
      await ref.read(sessionProvider.notifier).changePassword(_current.text, _new.text);
      if (mounted && !widget.first) {
        say(context, 'Password changed. Other devices were signed out.');
        Navigator.pop(context);
      }
    } catch (e) {
      if (mounted) setState(() { _busy = false; _error = e; });
    }
  }

  @override
  Widget build(BuildContext context) => AppPage(
        title: widget.first ? 'Choose your password' : 'Change password',
        actions: [if (widget.first) TextButton(onPressed: () => signOut(context, ref), child: const Text('Sign out', style: TextStyle(color: Colors.white)))],
        child: ListView(padding: const EdgeInsets.all(16), children: [
          const Text('Use at least 12 characters. A few unrelated words work well.'),
          for (final (label, c) in [(widget.first ? 'Temporary password' : 'Current password', _current), ('New password', _new), ('New password again', _again)])
            Padding(padding: const EdgeInsets.only(top: 12), child: TextField(controller: c, obscureText: true, decoration: InputDecoration(labelText: label))),
          if (_error != null) Padding(padding: const EdgeInsets.only(top: 12), child: Text('$_error', style: TextStyle(color: Theme.of(context).colorScheme.error))),
          const SizedBox(height: 16),
          FilledButton(onPressed: _busy ? null : _submit, child: const Text('Save password')),
        ]),
      );
}
