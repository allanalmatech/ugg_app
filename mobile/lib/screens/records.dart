import 'dart:convert';

import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:material_ui/material_ui.dart';

import '../core/models.dart';
import '../core/state.dart';
import '../widgets.dart';
import 'documents.dart';
import 'record_form.dart';
import 'reports.dart';

class RecordListScreen extends StatelessWidget {
  const RecordListScreen(this.kind, {super.key});
  final RecordKind kind;
  @override
  Widget build(BuildContext context) => AppPage(title: kind.plural, child: RecordList(kind));
}

/// A searchable, paged list of one kind of record.
class RecordList extends ConsumerStatefulWidget {
  const RecordList(this.kind, {super.key});
  final RecordKind kind;
  @override
  ConsumerState<RecordList> createState() => _RecordListState();
}

class _RecordListState extends ConsumerState<RecordList> {
  String _search = '', _status = '';
  int _page = 1;

  @override
  Widget build(BuildContext context) {
    final k = widget.kind;
    final d = ref.watch(sessionProvider).value!.definitions!;
    final fields = {for (final f in k.fields) f.name: f};
    final path = Uri(path: '/${k.path}', queryParameters: {'page': '$_page', if (_search != '') 'q': _search, if (_status != '') 'status': _status}).toString();
    return Column(children: [
      Padding(
        padding: const EdgeInsets.fromLTRB(12, 12, 12, 0),
        child: Row(children: [
          if (k.searchable) Expanded(child: TextField(textInputAction: TextInputAction.search, decoration: const InputDecoration(labelText: 'Search', isDense: true), onSubmitted: (t) => setState(() { _search = t.trim(); _page = 1; }))),
          if (k.searchable && k.workflow) const SizedBox(width: 8),
          if (k.workflow)
            Expanded(
              child: DropdownButtonFormField<String>(
                initialValue: _status,
                isExpanded: true,
                decoration: const InputDecoration(labelText: 'Status', isDense: true),
                items: [const DropdownMenuItem(value: '', child: Text('All')), for (final s in d.statuses.entries) DropdownMenuItem(value: s.key, child: Text(s.value))],
                onChanged: (s) => setState(() { _status = s ?? ''; _page = 1; }),
              ),
            ),
        ]),
      ),
      Expanded(
        child: Loaded(path, (context, data) => [
              if (k.canAdd) Align(alignment: Alignment.centerLeft, child: FilledButton.icon(icon: const Icon(Icons.add), label: Text('Add ${k.label.toLowerCase()}'), onPressed: () => open(context, RecordForm(k)).then((_) => ref.invalidate(readProvider(path))))),
              if (jsonList(data['items']).isEmpty) const Padding(padding: EdgeInsets.all(16), child: Text('Nothing here yet.')),
              for (final r in jsonList(data['items']))
                Card(
                  child: ListTile(
                    title: Text('${r['title']}'),
                    subtitle: Text([for (final c in k.columns) if (fields[c]!.show(r[c]) != '') '${fields[c]!.label}: ${fields[c]!.show(r[c])}'].join('\n')),
                    trailing: r['status'] == null ? const Icon(Icons.chevron_right) : statusTag(d, r['status'] as String),
                    onTap: () => open(context, RecordView(k, r['id'] as String)).then((_) => ref.invalidate(readProvider(path))),
                  ),
                ),
              if ((data['pages'] as int) > 1)
                Row(mainAxisAlignment: MainAxisAlignment.center, children: [
                  IconButton(tooltip: 'Previous page', icon: const Icon(Icons.chevron_left), onPressed: _page > 1 ? () => setState(() => _page--) : null),
                  Text('Page $_page of ${data['pages']}'),
                  IconButton(tooltip: 'Next page', icon: const Icon(Icons.chevron_right), onPressed: _page < (data['pages'] as int) ? () => setState(() => _page++) : null),
                ]),
            ]),
      ),
    ]);
  }
}

const _actionWords = {'submit': 'Submit for review', 'withdraw': 'Take back to draft', 'approve': 'Approve', 'reject': 'Send back', 'publish': 'Publish to members', 'unpublish': 'Stop publishing'};

class RecordView extends ConsumerStatefulWidget {
  const RecordView(this.kind, this.id, {super.key});
  final RecordKind kind;
  final String id;
  @override
  ConsumerState<RecordView> createState() => _RecordViewState();
}

class _RecordViewState extends ConsumerState<RecordView> {
  bool _busy = false;
  String get _path => '/${widget.kind.path}/${widget.id}';

  Future<void> _act(Json record, String action) async {
    var reason = '';
    if (action == 'approve' && !await confirm(context, 'Approve this record?', 'Your name is kept with the decision. Approving confirms the record only. It moves no money.', 'Approve')) return;
    if (action == 'reject') {
      final text = TextEditingController();
      if (!mounted) return;
      final ok = await showDialog<bool>(
        context: context,
        builder: (c) => AlertDialog(title: const Text('What needs to change?'), content: TextField(controller: text, autofocus: true, maxLength: 500, maxLines: 3), actions: [TextButton(onPressed: () => Navigator.pop(c), child: const Text('Cancel')), FilledButton(onPressed: () => Navigator.pop(c, true), child: const Text('Send back'))]),
      );
      reason = text.text;
      if (ok != true) return;
    }
    setState(() => _busy = true);
    try {
      await ref.read(apiProvider).post('$_path/decisions', {'action': action, 'row_version': record['row_version'], 'reason': reason});
    } catch (e) {
      if (mounted) say(context, e);
    }
    ref.invalidate(readProvider(_path));
    if (mounted) setState(() => _busy = false);
  }

  @override
  Widget build(BuildContext context) {
    final k = widget.kind;
    final session = ref.watch(sessionProvider).value;
    if (session?.definitions == null) return const Scaffold();
    return AppPage(
      title: k.label,
      child: Loaded(_path, (context, r) {
        final actions = (r['actions'] as List).cast<String>();
        final lines = (r['lines'] as Map?)?.cast<String, dynamic>() ?? {};
        return [
          Text('${r['title']}', style: Theme.of(context).textTheme.titleLarge),
          if (r['status'] != null) Padding(padding: const EdgeInsets.only(top: 6), child: Align(alignment: Alignment.centerLeft, child: statusTag(session!.definitions!, r['status'] as String))),
          Section(children: [
            for (final f in k.fields)
              if (f.show(r[f.name]) != '')
                f.reference == 'document' && Reference.from(r[f.name])?.id != null
                    ? ListTile(contentPadding: EdgeInsets.zero, title: Text(f.label), subtitle: Text(f.show(r[f.name])), trailing: const Icon(Icons.chevron_right), onTap: () => open(context, DocumentView(Reference.from(r[f.name])!.id!)))
                    : Labelled(f.label, f.show(r[f.name])),
          ]),
          if (_flags(r).isNotEmpty) Section(title: 'Needs attention', children: [for (final x in _flags(r)) Text('• $x')]),
          for (final l in k.lines)
            if (jsonList(lines[l.name]).isNotEmpty)
              Section(title: l.label, children: [
                DataGrid(columns: [for (final f in l.fields) f.label], numeric: [for (final f in l.fields) f.type == 'money' || f.type == 'int'], rows: [for (final row in jsonList(lines[l.name])) [for (final f in l.fields) f.show(row[f.name])]]),
              ]),
          if (k.type == 'member' && (session!.user.can('finance.view') || session.user.member?.id == widget.id))
            OutlinedButton(onPressed: () => open(context, ReportScreen('member_statement', 'Statement', member: widget.id)), child: const Text('Open statement')),
          Wrap(spacing: 8, runSpacing: 8, children: [
            if (actions.contains('edit')) OutlinedButton(onPressed: _busy ? null : () => open(context, RecordForm(k, existing: r)).then((_) => ref.invalidate(readProvider(_path))), child: const Text('Change')),
            for (final a in actions)
              if (_actionWords[a] != null) a == 'approve' || a == 'submit' ? FilledButton(onPressed: _busy ? null : () => _act(r, a), child: Text(_actionWords[a]!)) : OutlinedButton(onPressed: _busy ? null : () => _act(r, a), child: Text(_actionWords[a]!)),
          ]),
          if (jsonList(r['documents']).isNotEmpty) Section(title: 'Other documents', children: [for (final d in jsonList(r['documents'])) ListTile(contentPadding: EdgeInsets.zero, title: Text('${d['label']}'), trailing: const Icon(Icons.chevron_right), onTap: () => open(context, DocumentView(d['id'] as String)))]),
          if (jsonList(r['history']).isNotEmpty) Section(title: 'History', children: [for (final h in jsonList(r['history'])) Labelled('${h['by']}, ${moment(h['at'] as String)}', '${h['decision']}${h['reason'] == '' ? '' : ': ${h['reason']}'}')]),
        ];
      }),
    );
  }
}

/// The server keeps the remarks about a cash round as JSON text.
List<String> _flags(Json r) => switch (r['review_flags']) { final String s when s.startsWith('[') => (jsonDecode(s) as List).cast<String>(), final List l => l.cast<String>(), _ => const [] };
