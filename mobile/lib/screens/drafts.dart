import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:material_ui/material_ui.dart';

import '../core/models.dart';
import '../core/state.dart';
import '../widgets.dart';
import 'documents.dart';

/// Work that has not reached the server.
class DraftList extends ConsumerWidget {
  const DraftList({super.key});

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final drafts = ref.watch(draftsProvider).value ?? [];
    final notifier = ref.read(draftsProvider.notifier);
    return ListView(padding: const EdgeInsets.fromLTRB(12, 12, 12, 88), children: [
      const Text('These are only on this phone. They are not group records until the server has them, and signing out deletes them.'),
      const SizedBox(height: 8),
      OutlinedButton.icon(icon: const Icon(Icons.edit_note), label: const Text('Write a note'), onPressed: () => open(context, const CaptureScreen(note: true))),
      if (drafts.isEmpty) const Padding(padding: EdgeInsets.all(16), child: Text('Nothing is waiting.')),
      for (final d in drafts)
        Section(title: d.title, children: [
          Align(alignment: Alignment.centerLeft, child: StatusTag(d.problem == '' ? 'Not sent yet' : 'Refused by the server', warn: true)),
          const SizedBox(height: 6),
          Text('${d.isDocument ? '${d.files.length} page${d.files.length == 1 ? '' : 's'} or file' : 'Record'}, ${moment(d.createdAt)}'),
          if (d.problem != '') Text(d.problem, style: TextStyle(color: Theme.of(context).colorScheme.error)),
          if (notifier.progress[d.id] case final double p) Padding(padding: const EdgeInsets.symmetric(vertical: 8), child: LinearProgressIndicator(value: p == 0 ? null : p, semanticsLabel: 'Sending')),
          Row(children: [
            FilledButton(
              onPressed: notifier.progress.containsKey(d.id)
                  ? null
                  : () async {
                      final sent = await notifier.send(d);
                      if (context.mounted) say(context, sent == null ? 'Not sent.' : 'Saved on the server.');
                    },
              child: const Text('Send now'),
            ),
            const SizedBox(width: 8),
            TextButton(
              onPressed: () async {
                if (await confirm(context, 'Delete this draft?', 'It has not reached the server, so it cannot be brought back.', 'Delete')) await notifier.remove(d);
              },
              child: const Text('Delete'),
            ),
          ]),
        ]),
    ]);
  }
}
