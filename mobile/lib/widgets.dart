import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:material_ui/material_ui.dart';

import 'core/models.dart';
import 'core/state.dart';

/// A screen with the title bar and the "no connection" line.
class AppPage extends ConsumerWidget {
  const AppPage({super.key, required this.title, required this.child, this.actions, this.button, this.bottom});
  final String title;
  final Widget child;
  final List<Widget>? actions;
  final Widget? button, bottom;

  @override
  Widget build(BuildContext context, WidgetRef ref) => Scaffold(
        appBar: AppBar(title: Text(title), actions: actions),
        floatingActionButton: button,
        bottomNavigationBar: bottom,
        body: SafeArea(
          child: Column(children: [
            if (ref.watch(offlineProvider))
              const Material(color: Color(0xFFFBF1D9), child: ListTile(dense: true, leading: Icon(Icons.cloud_off), title: Text('No connection. Drafts stay on this phone until you are back online.'))),
            Expanded(child: child),
          ]),
        ),
      );
}

class Problem extends StatelessWidget {
  const Problem(this.error, {super.key, this.onRetry, this.extra});
  final Object error;
  final VoidCallback? onRetry;
  final Widget? extra;

  @override
  Widget build(BuildContext context) => Center(
        child: Padding(
          padding: const EdgeInsets.all(24),
          child: Column(mainAxisSize: MainAxisSize.min, children: [
            Text('$error', textAlign: TextAlign.center),
            const SizedBox(height: 16),
            if (onRetry != null) FilledButton(onPressed: onRetry, child: const Text('Try again')),
            ?extra,
          ]),
        ),
      );
}

/// Shows an address from the server, with loading, error and pull-to-refresh.
class Loaded extends ConsumerWidget {
  const Loaded(this.path, this.builder, {super.key});
  final String path;
  final List<Widget> Function(BuildContext, Json) builder;

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final data = ref.watch(readProvider(path));
    Future<void> reload() => ref.refresh(readProvider(path).future).then((_) {}, onError: (_) {});
    return switch (data) {
      AsyncValue(:final value?) => RefreshIndicator(onRefresh: reload, child: ListView(physics: const AlwaysScrollableScrollPhysics(), padding: const EdgeInsets.fromLTRB(12, 12, 12, 88), children: builder(context, value))),
      AsyncError(:final error) => Problem(error, onRetry: () => ref.invalidate(readProvider(path))),
      _ => const Center(child: CircularProgressIndicator()),
    };
  }
}

class Section extends StatelessWidget {
  const Section({super.key, this.title, required this.children, this.onTap});
  final String? title;
  final List<Widget> children;
  final VoidCallback? onTap;

  @override
  Widget build(BuildContext context) => Card(
        clipBehavior: Clip.antiAlias,
        child: InkWell(
          onTap: onTap,
          child: Padding(
            padding: const EdgeInsets.all(16),
            child: Column(crossAxisAlignment: CrossAxisAlignment.stretch, children: [
              if (title != null) Padding(padding: const EdgeInsets.only(bottom: 8), child: Semantics(header: true, child: Text(title!, style: Theme.of(context).textTheme.titleMedium))),
              ...children,
            ]),
          ),
        ),
      );
}

class Labelled extends StatelessWidget {
  const Labelled(this.label, this.text, {super.key});
  final String label, text;

  @override
  Widget build(BuildContext context) => Padding(
        padding: const EdgeInsets.only(bottom: 10),
        child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [Text(label, style: Theme.of(context).textTheme.bodySmall), SelectableText(text)]),
      );
}

/// Status is always a word, never only a colour.
class StatusTag extends StatelessWidget {
  const StatusTag(this.text, {super.key, this.good = false, this.warn = false});
  final String text;
  final bool good, warn;

  @override
  Widget build(BuildContext context) => Container(
        padding: const EdgeInsets.symmetric(horizontal: 8, vertical: 3),
        decoration: BoxDecoration(color: good ? const Color(0xFFDDEDE3) : warn ? const Color(0xFFFBF1D9) : const Color(0xFFE9E6DD), borderRadius: BorderRadius.circular(12)),
        child: Text(text, style: const TextStyle(fontSize: 13, fontWeight: FontWeight.w600, color: Color(0xFF222222))),
      );
}

StatusTag statusTag(Definitions d, String status) => StatusTag(d.statuses[status] ?? status, good: status == 'approved', warn: status == 'submitted' || status == 'rejected');

class DataGrid extends StatelessWidget {
  const DataGrid({super.key, required this.columns, required this.numeric, required this.rows, this.totals});
  final List<String> columns;
  final List<bool> numeric;
  final List<List<String>> rows;
  final List<String>? totals;

  @override
  Widget build(BuildContext context) {
    TableRow row(List<String> cells, {bool strong = false, Color? color}) => TableRow(decoration: BoxDecoration(color: color), children: [
          for (final (i, c) in cells.indexed)
            Padding(padding: const EdgeInsets.all(8), child: Text(c, textAlign: numeric[i] ? TextAlign.right : TextAlign.left, style: TextStyle(fontWeight: strong ? FontWeight.w700 : null))),
        ]);
    return SingleChildScrollView(
      scrollDirection: Axis.horizontal,
      child: Table(
        border: TableBorder.all(color: const Color(0xFFDDD8CB)),
        defaultColumnWidth: const IntrinsicColumnWidth(),
        columnWidths: {for (final (i, _) in columns.indexed) if (!numeric[i]) i: const MinColumnWidth(FixedColumnWidth(220), IntrinsicColumnWidth())},
        children: [row(columns, strong: true, color: const Color(0xFFE7F0EA)), for (final r in rows) row(r), if (totals != null) row(totals!, strong: true, color: const Color(0xFFFBF1D9))],
      ),
    );
  }
}

void say(BuildContext context, Object message) => ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text('$message')));

Future<bool> confirm(BuildContext context, String title, String text, String yes) async =>
    await showDialog<bool>(
      context: context,
      builder: (c) => AlertDialog(title: Text(title), content: Text(text), actions: [TextButton(onPressed: () => Navigator.pop(c, false), child: const Text('Cancel')), FilledButton(onPressed: () => Navigator.pop(c, true), child: Text(yes))]),
    ) ??
    false;

Future<T?> open<T>(BuildContext context, Widget screen) => Navigator.of(context).push<T>(MaterialPageRoute(builder: (_) => screen));
