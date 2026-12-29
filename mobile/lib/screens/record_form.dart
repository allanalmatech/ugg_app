import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:material_ui/material_ui.dart';

import '../core/api.dart';
import '../core/drafts.dart';
import '../core/models.dart';
import '../core/state.dart';
import '../widgets.dart';

/// Kinds that may wait on the phone when there is no connection. Money records never do.
const offlineKinds = {'meeting', 'minutes', 'activity', 'action'};

typedef Values = Map<String, String>;

/// Adds or changes any kind of record. The fields, choices and checks come from the server.
class RecordForm extends ConsumerStatefulWidget {
  const RecordForm(this.kind, {super.key, this.existing});
  final RecordKind kind;
  final Json? existing;
  @override
  ConsumerState<RecordForm> createState() => _RecordFormState();
}

class _RecordFormState extends ConsumerState<RecordForm> {
  final _key = newKey();
  List<FieldInfo>? _fields;
  List<LineInfo> _lineInfo = [];
  Values _values = {};
  Map<String, List<Values>> _lines = {};
  Map<String, String> _errors = {};
  int? _version;
  Object? _loadError;
  String _message = '';
  bool _busy = false;

  /// Changes whenever values are set from outside, so the inputs are rebuilt.
  int _generation = 0;

  @override
  void initState() {
    super.initState();
    _load();
  }

  Values _read(List<FieldInfo> fields, Json from) => {for (final f in fields) f.name: f.input(from[f.name])};

  Map<String, List<Values>> _readLines(Json r) => {for (final l in _lineInfo) l.name: [for (final row in jsonList((r['lines'] as Map?)?[l.name])) _read(l.fields, row)]};

  Future<void> _load() async {
    setState(() => _loadError = null);
    try {
      final e = widget.existing;
      final form = await ref.read(apiProvider).get('/forms/${widget.kind.type}${e?['meeting_date'] == null ? '' : '?date=${e!['meeting_date']}'}');
      if (!mounted) return;
      setState(() {
        _fields = [for (final f in jsonList(form['fields'])) FieldInfo(f)];
        _lineInfo = [for (final l in jsonList(form['lines'])) LineInfo(l)];
        if (e != null) {
          _version = e['row_version'] as int;
          _values = _read(_fields!, e);
          _lines = _readLines(e);
        } else {
          final suggested = (form['suggested'] as Map?)?.cast<String, dynamic>() ?? {};
          _values = {for (final f in _fields!) f.name: '${suggested[f.name] ?? f.defaultValue ?? ''}'};
          _lines = {for (final l in _lineInfo) l.name: []};
        }
        // One row for each member expected on the day.
        final expected = [for (final m in form['expected'] as List? ?? []) Reference.from(m)!.id!];
        final there = {for (final r in _lines['attendance'] ?? <Values>[]) r['member_id']};
        _lines['attendance']?.addAll([for (final m in expected) if (!there.contains(m)) {'member_id': m}]);
      });
    } catch (e) {
      if (mounted) setState(() => _loadError = e);
    }
  }

  Json get _payload => {
        ..._values,
        if (_lineInfo.isNotEmpty)
          'lines': {
            for (final l in _lineInfo)
              l.name: l.name == 'attendance' ? [for (final r in _lines[l.name]!) if ((r['attendance_status'] ?? '') != '') r] : _lines[l.name],
          },
      };

  Future<void> _save() async {
    setState(() { _busy = true; _errors = {}; _message = ''; });
    final api = ref.read(apiProvider);
    final path = '/${widget.kind.path}';
    try {
      if (widget.existing == null) {
        await api.post(path, {..._payload, 'idempotency_key': _key});
      } else {
        await api.patch('$path/${widget.existing!['id']}', {..._payload, 'row_version': _version});
      }
      if (!mounted) return;
      say(context, 'Saved on the server${widget.kind.workflow ? ' as a draft. Submit it when it is ready' : ''}.');
      Navigator.pop(context);
    } on OfflineError catch (e) {
      if (widget.existing == null && offlineKinds.contains(widget.kind.type)) {
        await ref.read(draftsProvider.notifier).add(id: _key, title: '${widget.kind.label}: ${_values['title'] ?? _values['description'] ?? date(_values['meeting_date'] ?? '')}', path: path, fields: _payload);
        if (!mounted) return;
        say(context, 'Kept on this phone only. It will be sent when you are online.');
        Navigator.pop(context);
      } else {
        _fail('$e Nothing was saved.');
      }
    } on ApiError catch (e) {
      if (e.code == 'CONFLICT' && widget.existing != null) {
        await _conflict(e);
      } else {
        _fail(e.message, e.fields);
      }
    }
  }

  void _fail(String message, [Map<String, String> fields = const {}]) {
    if (mounted) setState(() { _busy = false; _message = message; _errors = fields; });
  }

  /// Shows both versions and lets the person choose. Nothing is overwritten without that.
  Future<void> _conflict(ApiError error) async {
    try {
      final server = await ref.read(apiProvider).get('/${widget.kind.path}/${widget.existing!['id']}');
      if (!mounted) return;
      if (server['row_version'] == _version || !(server['actions'] as List).contains('edit')) return _fail(error.message);
      final theirs = _read(_fields!, server);
      final theirLines = _readLines(server);
      final differences = [
        for (final f in _fields!)
          if (theirs[f.name] != (_values[f.name] ?? '')) (f.name, f.label, _text(f, theirs[f.name]!), _text(f, _values[f.name] ?? '')),
        for (final l in _lineInfo)
          if (_rowText(l, theirLines[l.name]!) != _rowText(l, _lines[l.name]!)) ('lines.${l.name}', l.label, _rowText(l, theirLines[l.name]!), _rowText(l, _lines[l.name]!)),
      ];
      final mine = differences.isEmpty ? <String>{} : await open<Set<String>>(context, ConflictScreen(differences));
      if (!mounted) return;
      if (mine == null) return _fail('Not saved. Someone else changed this record.');
      setState(() {
        for (final f in _fields!) {
          if (!mine.contains(f.name)) _values[f.name] = theirs[f.name]!;
        }
        for (final l in _lineInfo) {
          if (!mine.contains('lines.${l.name}')) _lines[l.name] = theirLines[l.name]!;
        }
        _version = server['row_version'] as int;
        _generation++;
        _busy = false;
        _message = 'Check the combined record, then save again.';
      });
    } catch (e) {
      _fail('$e');
    }
  }

  String _text(FieldInfo f, String v) => v == '' ? '(empty)' : f.options[v] ?? (f.type == 'money' ? money(v) : f.type == 'date' ? date(v) : v);
  String _rowText(LineInfo l, List<Values> rows) =>
      [for (final r in rows) if (l.name != 'attendance' || (r['attendance_status'] ?? '') != '') [for (final f in l.fields) if ((r[f.name] ?? '') != '') _text(f, r[f.name]!)].join(', ')].join('\n');

  @override
  Widget build(BuildContext context) => AppPage(
        title: '${widget.existing == null ? 'Add' : 'Change'} ${widget.kind.label.toLowerCase()}',
        child: _fields == null
            ? (_loadError == null ? const Center(child: CircularProgressIndicator()) : Problem(_loadError!, onRetry: _load))
            : ListView(key: ValueKey(_generation), padding: const EdgeInsets.fromLTRB(12, 12, 12, 40), children: [
                if (widget.kind.intro != '') Padding(padding: const EdgeInsets.only(bottom: 12), child: Text(widget.kind.intro)),
                for (final f in _fields!) FieldInput(f, _values, error: _errors[f.name], onChanged: () => setState(() {})),
                for (final l in _lineInfo) _lineSection(l),
                if (_message != '') Padding(padding: const EdgeInsets.symmetric(vertical: 8), child: Text(_message, key: const Key('message'), style: TextStyle(color: Theme.of(context).colorScheme.error))),
                FilledButton(onPressed: _busy ? null : _save, child: Text(_busy ? 'Saving…' : 'Save')),
              ]),
      );

  Widget _lineSection(LineInfo l) => Section(title: l.label, children: [
        if (_errors['lines.${l.name}'] != null) Text(_errors['lines.${l.name}']!, style: TextStyle(color: Theme.of(context).colorScheme.error)),
        for (final (i, row) in _lines[l.name]!.indexed)
          Padding(
            key: ObjectKey(row),
            padding: const EdgeInsets.only(bottom: 12),
            child: Column(children: [
              for (final f in l.fields) FieldInput(f, row, onChanged: () => setState(() {})),
              if (l.name != 'attendance') Align(alignment: Alignment.centerRight, child: TextButton.icon(icon: const Icon(Icons.delete_outline), label: const Text('Remove'), onPressed: () => setState(() => _lines[l.name]!.removeAt(i)))),
              const Divider(),
            ]),
          ),
        OutlinedButton.icon(icon: const Icon(Icons.add), label: const Text('Add a row'), onPressed: () => setState(() => _lines[l.name]!.add({for (final f in l.fields) f.name: f.defaultValue ?? ''}))),
      ]);
}

/// One input for a field from the server.
class FieldInput extends StatelessWidget {
  const FieldInput(this.field, this.values, {super.key, this.error, required this.onChanged});
  final FieldInfo field;
  final Values values;
  final String? error;
  final VoidCallback onChanged;

  @override
  Widget build(BuildContext context) {
    final f = field;
    final value = values[f.name] ?? '';
    void put(String v) {
      values[f.name] = v;
      onChanged();
    }

    final decoration = InputDecoration(labelText: '${f.label}${f.required ? '' : ' (optional)'}', helperText: f.hint == '' ? null : f.hint, helperMaxLines: 3, errorText: error, errorMaxLines: 4);
    final input = switch (f.type) {
      'bool' => SwitchListTile(title: Text(f.label), value: value == '1', onChanged: (v) => put(v ? '1' : '0')),
      'select' || 'reference' => DropdownButtonFormField<String>(
          initialValue: f.options.containsKey(value) ? value : '',
          isExpanded: true,
          decoration: decoration,
          items: [const DropdownMenuItem(value: '', child: Text('')), for (final o in f.options.entries) DropdownMenuItem(value: o.key, child: Text(o.value, overflow: TextOverflow.ellipsis))],
          onChanged: (v) => put(v ?? ''),
        ),
      'date' || 'time' => InkWell(
          onTap: () async {
            if (f.type == 'date') {
              final d = await showDatePicker(context: context, initialDate: DateTime.tryParse(value) ?? DateTime.now(), firstDate: DateTime(2000), lastDate: DateTime(2100));
              if (d != null) put(d.toIso8601String().substring(0, 10));
            } else {
              final parts = value.split(':');
              final t = await showTimePicker(context: context, initialTime: parts.length > 1 ? TimeOfDay(hour: int.parse(parts[0]), minute: int.parse(parts[1])) : const TimeOfDay(hour: 18, minute: 0));
              if (t != null) put('${'${t.hour}'.padLeft(2, '0')}:${'${t.minute}'.padLeft(2, '0')}');
            }
          },
          child: InputDecorator(
            isEmpty: value == '',
            decoration: decoration.copyWith(suffixIcon: value == '' ? Icon(f.type == 'date' ? Icons.event : Icons.schedule) : IconButton(tooltip: 'Clear', icon: const Icon(Icons.clear), onPressed: () => put(''))),
            child: Text(f.type == 'date' ? date(value) : value),
          ),
        ),
      _ => TextFormField(
          initialValue: value,
          decoration: decoration,
          minLines: f.type == 'textarea' ? 4 : 1,
          maxLines: f.type == 'textarea' ? 14 : 1,
          keyboardType: f.type == 'money' || f.type == 'int' ? const TextInputType.numberWithOptions(decimal: true) : f.type == 'textarea' ? TextInputType.multiline : TextInputType.text,
          onChanged: (v) => values[f.name] = v,
        ),
    };
    return Padding(padding: const EdgeInsets.only(bottom: 14), child: input);
  }
}

/// Both versions of every field that differs. Returns the fields where the person's own version wins, or null.
class ConflictScreen extends StatefulWidget {
  const ConflictScreen(this.differences, {super.key});
  final List<(String name, String label, String server, String mine)> differences;
  @override
  State<ConflictScreen> createState() => _ConflictScreenState();
}

class _ConflictScreenState extends State<ConflictScreen> {
  final _mine = <String>{};
  @override
  Widget build(BuildContext context) => AppPage(
        title: 'Someone else changed this',
        child: ListView(padding: const EdgeInsets.all(12), children: [
          const Text('Choose which version to keep. The version on the server is chosen unless you change it.'),
          for (final (name, label, server, mine) in widget.differences)
            Section(title: label, children: [
              RadioGroup<bool>(
                groupValue: _mine.contains(name),
                onChanged: (v) => setState(() => v! ? _mine.add(name) : _mine.remove(name)),
                child: Column(children: [
                  RadioListTile(value: false, title: const Text('On the server'), subtitle: Text(server == '' ? '(empty)' : server)),
                  RadioListTile(value: true, title: const Text('Yours'), subtitle: Text(mine == '' ? '(empty)' : mine)),
                ]),
              ),
            ]),
          const SizedBox(height: 12),
          FilledButton(onPressed: () => Navigator.pop(context, _mine), child: const Text('Use these')),
        ]),
      );
}
