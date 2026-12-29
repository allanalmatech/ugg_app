import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:material_ui/material_ui.dart';

import '../core/models.dart';
import '../core/state.dart';
import '../widgets.dart';
import 'records.dart';

class ReportsScreen extends ConsumerWidget {
  const ReportsScreen({super.key});
  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final session = ref.watch(sessionProvider).value;
    // A statement is about one person: an officer picks the member first.
    Widget target(Json r) {
      final member = session!.user.can('finance.view') ? session.definitions!.kinds['member'] : null;
      return r['key'] == 'member_statement' && member != null ? RecordListScreen(member) : ReportScreen(r['key'] as String, r['title'] as String, member: r['key'] == 'member_statement' ? session.user.member?.id : null);
    }

    return AppPage(
        title: 'Reports',
        child: Loaded('/reports', (context, d) => [
              if (jsonList(d['items']).isEmpty) const Text('Your role has no reports.'),
              for (final r in jsonList(d['items']))
                if (r['key'] != 'acknowledgment') Card(child: ListTile(title: Text('${r['title']}'), subtitle: Text(r['key'] == 'member_statement' && session!.user.can('finance.view') ? 'Choose the member, then open the statement' : '${r['description']}'), trailing: const Icon(Icons.chevron_right), onTap: () => open(context, target(r)))),
            ]),
      );
  }
}

/// A report to read. Files for printing are made on the website, so no copy stays on the phone.
class ReportScreen extends StatefulWidget {
  const ReportScreen(this.report, this.title, {super.key, this.member});
  final String report, title;
  final String? member;
  @override
  State<ReportScreen> createState() => _ReportScreenState();
}

class _ReportScreenState extends State<ReportScreen> {
  DateTimeRange? _range;
  String _day(DateTime d) => d.toIso8601String().substring(0, 10);

  @override
  Widget build(BuildContext context) {
    final query = {'member': ?widget.member, if (_range != null) 'from': _day(_range!.start), if (_range != null) 'to': _day(_range!.end)};
    return AppPage(
      title: widget.title,
      actions: [
        IconButton(
          tooltip: 'Choose dates',
          icon: const Icon(Icons.date_range),
          onPressed: () async {
            final r = await showDateRangePicker(context: context, firstDate: DateTime(2015), lastDate: DateTime.now(), initialDateRange: _range);
            if (r != null) setState(() => _range = r);
          },
        ),
      ],
      child: Loaded(Uri(path: '/reports/${widget.report}', queryParameters: query.isEmpty ? null : query).toString(), (context, d) => [
            Text('${d['title']}', style: Theme.of(context).textTheme.titleLarge),
            Text('${d['period']}. Amounts in ${d['currency']}.'),
            for (final s in jsonList(d['sections'])) _section(s),
            for (final n in d['notes'] as List) Padding(padding: const EdgeInsets.only(top: 6), child: Text('$n', style: Theme.of(context).textTheme.bodySmall)),
          ]),
    );
  }

  Widget _section(Json s) {
    final columns = jsonList(s['columns']);
    List<String> cells(List row) => [
          for (final (i, v) in row.indexed) v == null || v == '' ? '' : switch (columns[i]['type']) { 'money' => money('$v'), 'date' => date('$v'), _ => '$v' },
        ];
    final rows = [for (final r in s['rows'] as List) cells(r as List)];
    return Section(title: s['heading'] as String, children: [
      if (rows.isEmpty) const Text('Nothing in this period.') else DataGrid(columns: [for (final c in columns) '${c['label']}'], numeric: [for (final c in columns) c['type'] == 'money' || c['type'] == 'number'], rows: rows, totals: s['totals'] == null ? null : cells(s['totals'] as List)),
    ]);
  }
}
