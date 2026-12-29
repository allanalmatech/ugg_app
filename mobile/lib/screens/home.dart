import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:material_ui/material_ui.dart';

import '../core/models.dart';
import '../core/state.dart';
import '../widgets.dart';
import 'account.dart';
import 'documents.dart';
import 'drafts.dart';
import 'records.dart';
import 'reports.dart';

class HomeScreen extends ConsumerStatefulWidget {
  const HomeScreen({super.key});
  @override
  ConsumerState<HomeScreen> createState() => _HomeScreenState();
}

class _HomeScreenState extends ConsumerState<HomeScreen> {
  int _tab = 0;

  @override
  void initState() {
    super.initState();
    // Anything left from an earlier visit goes out as soon as the app opens.
    WidgetsBinding.instance.addPostFrameCallback((_) async {
      await ref.read(draftsProvider.future);
      if (mounted) await ref.read(draftsProvider.notifier).sendWaiting();
    });
  }

  @override
  Widget build(BuildContext context) {
    final session = ref.watch(sessionProvider).value;
    if (session?.definitions == null) return const Scaffold();
    final uploads = session!.user.can('documents.upload');
    final waiting = ref.watch(draftsProvider).value?.length ?? 0;
    final tabs = <(String, IconData, Widget)>[
      ('Overview', Icons.home_outlined, const Overview()),
      ('Meetings', Icons.event_outlined, RecordList(session.definitions!.kinds['meeting']!)),
      ('Documents', Icons.folder_outlined, const DocumentList()),
      if (uploads) ('Drafts', Icons.edit_note, const DraftList()),
      ('More', Icons.menu, const MoreList()),
    ];
    final tab = _tab.clamp(0, tabs.length - 1);
    return AppPage(
      title: tab == 0 ? 'Unity Growth Group' : tabs[tab].$1,
      actions: [if (tab == 0) IconButton(tooltip: 'Search', icon: const Icon(Icons.search), onPressed: () => open(context, const SearchScreen()))],
      button: uploads && tab != 4 && tab != 1 ? FloatingActionButton.extended(onPressed: () => open(context, const CaptureScreen()), icon: const Icon(Icons.photo_camera_outlined), label: const Text('Add document')) : null,
      bottom: NavigationBar(
        selectedIndex: tab,
        onDestinationSelected: (i) => setState(() => _tab = i),
        destinations: [for (final (label, icon, _) in tabs) NavigationDestination(icon: Badge(isLabelVisible: label == 'Drafts' && waiting > 0, label: Text('$waiting'), child: Icon(icon)), label: label)],
      ),
      child: tabs[tab].$3,
    );
  }
}

class Overview extends ConsumerWidget {
  const Overview({super.key});

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final kinds = ref.watch(sessionProvider).value!.definitions!.kinds;
    final big = Theme.of(context).textTheme.titleLarge;
    return Loaded('/dashboard', (context, d) {
      Json? part(String key) => (d[key] as Map?)?.cast<String, dynamic>();
      final next = part('next_meeting'), money_ = part('money'), own = part('own'), members = part('membership'), last = part('last_meeting'), work = part('governance');
      final queue = jsonList(d['review_queue']);
      return [
        if (queue.isNotEmpty)
          Section(title: 'Waiting for your decision', children: [for (final q in queue) RecordTile(type: q['type'] as String, id: q['id'] as String, title: q['title'] as String, subtitle: q['type_label'] as String)]),
        if (next != null)
          Section(title: 'Next meeting', onTap: () => open(context, RecordView(kinds['meeting']!, next['id'] as String)), children: [Text(date(next['date'] as String), style: big), Text('${next['time']}${next['venue'] == '' ? '' : ', ${next['venue']}'}')])
        else
          Section(title: 'Next usual sitting', children: [Text(moment((part('next_usual_sitting')!)['starts_at'] as String), style: big), const Text("From the group's usual day. No meeting is scheduled yet.")]),
        if (own != null)
          Section(title: 'Your record', onTap: () => open(context, RecordView(kinds['member']!, own['member_id'] as String)), children: [Text('${own['currency']} ${money(own['outstanding'] as String)} outstanding', style: big), Text('Paid ${money(own['applied'] as String)} of ${money(own['assessed'] as String)} assessed')]),
        if (money_ != null)
          Section(title: 'Money held', onTap: () => open(context, const ReportScreen('position', 'Consolidated position')), children: [
            Text('${money_['currency']} ${money(money_['verified_total'] as String)}', style: big),
            const Align(alignment: Alignment.centerLeft, child: StatusTag('Verified', good: true)),
            const SizedBox(height: 8),
            Text('${money_['currency']} ${money(money_['unverified_total'] as String)}'),
            const Align(alignment: Alignment.centerLeft, child: StatusTag('Not verified', warn: true)),
            const SizedBox(height: 8),
            for (final a in jsonList(money_['accounts'])) Text('${a['name']}: ${money(a['balance'] as String)}, ${date(a['as_of'] as String)}', style: Theme.of(context).textTheme.bodySmall),
          ]),
        if (members != null) Section(title: 'Members', onTap: () => open(context, RecordListScreen(kinds['member']!)), children: [Text('${members['active']} active', style: big), Text('${members['shares']} shares, by approved changes')]),
        if (work != null) Section(title: 'Actions', onTap: () => open(context, RecordListScreen(kinds['action']!)), children: [Text('${work['open_actions']} open, ${work['overdue_actions']} overdue')]),
        if (last != null)
          Section(title: 'Last meeting, ${date(last['date'] as String)}', onTap: () => open(context, RecordView(kinds['meeting']!, last['id'] as String)), children: [
            for (final c in jsonList(last['checklist'])) Padding(padding: const EdgeInsets.symmetric(vertical: 3), child: Row(children: [StatusTag(c['done'] == true ? 'Done' : 'Open', good: c['done'] == true, warn: c['done'] != true), const SizedBox(width: 8), Expanded(child: Text('${c['label']}: ${c['detail']}'))])),
          ]),
      ];
    });
  }
}

const sectionNames = {'members': 'Members', 'meetings': 'Meetings', 'rounds': 'Cash rounds', 'treasury': 'Treasury', 'accounts': 'Accounts', 'activities': 'Activities', 'settings': 'Imports'};

class MoreList extends ConsumerWidget {
  const MoreList({super.key});

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final session = ref.watch(sessionProvider).value!;
    final bySection = <String, List<RecordKind>>{};
    for (final k in session.definitions!.kinds.values) {
      (bySection[k.section] ??= []).add(k);
    }
    return ListView(children: [
      ListTile(leading: const Icon(Icons.person_outline), title: Text(session.user.name), subtitle: Text(session.user.member?.label ?? 'Not linked to a member')),
      ListTile(leading: const Icon(Icons.fact_check_outlined), title: const Text('Waiting for your decision'), onTap: () => open(context, const ApprovalsScreen())),
      ListTile(leading: const Icon(Icons.notifications_outlined), title: const Text('Notices'), onTap: () => open(context, const NoticesScreen())),
      ListTile(leading: const Icon(Icons.table_chart_outlined), title: const Text('Reports'), onTap: () => open(context, const ReportsScreen())),
      for (final s in bySection.entries)
        ExpansionTile(leading: const Icon(Icons.list_alt), title: Text(sectionNames[s.key] ?? s.key), children: [for (final k in s.value) ListTile(contentPadding: const EdgeInsets.only(left: 72, right: 16), title: Text(k.plural), onTap: () => open(context, RecordListScreen(k)))]),
      ListTile(leading: const Icon(Icons.key), title: const Text('Change password'), onTap: () => open(context, const PasswordScreen())),
      ListTile(leading: const Icon(Icons.logout), title: const Text('Sign out'), onTap: () => signOut(context, ref)),
    ]);
  }
}

class ApprovalsScreen extends StatelessWidget {
  const ApprovalsScreen({super.key});
  @override
  Widget build(BuildContext context) => AppPage(
        title: 'Waiting for your decision',
        child: Loaded('/approvals', (context, d) => [
              if (jsonList(d['items']).isEmpty) const Text('Nothing is waiting for you.'),
              for (final q in jsonList(d['items'])) Card(child: RecordTile(type: q['type'] as String, id: q['id'] as String, title: q['title'] as String, subtitle: '${q['type_label']}, ${moment(q['submitted_at'] as String)}')),
            ]),
      );
}

class NoticesScreen extends ConsumerWidget {
  const NoticesScreen({super.key});
  @override
  Widget build(BuildContext context, WidgetRef ref) => AppPage(
        title: 'Notices',
        actions: [
          IconButton(
            tooltip: 'Mark all read',
            icon: const Icon(Icons.done_all),
            onPressed: () async {
              try {
                await ref.read(apiProvider).post('/notifications/read');
                ref.invalidate(readProvider('/notifications'));
              } catch (e) {
                if (context.mounted) say(context, e);
              }
            },
          ),
        ],
        child: Loaded('/notifications', (context, d) => [
              if (jsonList(d['items']).isEmpty) const Text('No notices.'),
              for (final n in jsonList(d['items'])) Card(child: RecordTile(type: n['record_type'] as String, id: n['record_id'] as String, title: n['message'] as String, subtitle: '${n['read'] == true ? '' : 'New. '}${moment(n['created_at'] as String)}')),
            ]),
      );
}

class SearchScreen extends StatefulWidget {
  const SearchScreen({super.key});
  @override
  State<SearchScreen> createState() => _SearchScreenState();
}

class _SearchScreenState extends State<SearchScreen> {
  String _text = '';
  @override
  Widget build(BuildContext context) => AppPage(
        title: 'Search',
        child: Column(children: [
          Padding(padding: const EdgeInsets.all(12), child: TextField(autofocus: true, textInputAction: TextInputAction.search, decoration: const InputDecoration(labelText: 'Name, minutes, document or reference', prefixIcon: Icon(Icons.search)), onSubmitted: (t) => setState(() => _text = t.trim()))),
          if (_text.length > 1)
            Expanded(
              child: Loaded('/search?q=${Uri.encodeQueryComponent(_text)}', (context, d) => [
                    if (jsonList(d['items']).isEmpty) const Text('Nothing found.'),
                    for (final r in jsonList(d['items'])) Card(child: RecordTile(type: r['type'] as String, id: r['id'] as String, title: r['title'] as String, subtitle: r['type_label'] as String)),
                  ]),
            ),
        ]),
      );
}

/// Opens any kind of record or document the person can see.
class RecordTile extends ConsumerWidget {
  const RecordTile({super.key, required this.type, required this.id, required this.title, this.subtitle = ''});
  final String type, id, title, subtitle;

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final kind = ref.watch(sessionProvider).value?.definitions?.kinds[type];
    return ListTile(
      title: Text(title),
      subtitle: subtitle == '' ? null : Text(subtitle),
      trailing: const Icon(Icons.chevron_right),
      onTap: type == 'document' ? () => open(context, DocumentView(id)) : kind == null ? null : () => open(context, RecordView(kind, id)),
    );
  }
}
