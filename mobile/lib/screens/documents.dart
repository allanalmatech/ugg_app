import 'dart:convert';
import 'dart:io';
import 'dart:typed_data';

import 'package:crop_your_image/crop_your_image.dart';
import 'package:file_picker/file_picker.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:image_picker/image_picker.dart';
import 'package:material_ui/material_ui.dart';

import '../core/api.dart';
import '../core/models.dart';
import '../core/state.dart';
import '../widgets.dart';

class DocumentList extends ConsumerStatefulWidget {
  const DocumentList({super.key});
  @override
  ConsumerState<DocumentList> createState() => _DocumentListState();
}

class _DocumentListState extends ConsumerState<DocumentList> {
  String _search = '', _category = '';
  int _page = 1;

  @override
  Widget build(BuildContext context) {
    final d = ref.watch(sessionProvider).value!.definitions!;
    final path = Uri(path: '/documents', queryParameters: {'page': '$_page', if (_search != '') 'q': _search, if (_category != '') 'category': _category}).toString();
    return Column(children: [
      Padding(
        padding: const EdgeInsets.fromLTRB(12, 12, 12, 0),
        child: Row(children: [
          Expanded(child: TextField(textInputAction: TextInputAction.search, decoration: const InputDecoration(labelText: 'Search', isDense: true), onSubmitted: (t) => setState(() { _search = t.trim(); _page = 1; }))),
          const SizedBox(width: 8),
          Expanded(
            child: DropdownButtonFormField<String>(
              initialValue: _category,
              isExpanded: true,
              decoration: const InputDecoration(labelText: 'Kind', isDense: true),
              items: [const DropdownMenuItem(value: '', child: Text('All')), for (final c in d.categories.entries) DropdownMenuItem(value: c.key, child: Text(c.value))],
              onChanged: (c) => setState(() { _category = c ?? ''; _page = 1; }),
            ),
          ),
        ]),
      ),
      Expanded(
        child: Loaded(path, (context, data) => [
              if (jsonList(data['items']).isEmpty) const Padding(padding: EdgeInsets.all(16), child: Text('No documents.')),
              for (final x in jsonList(data['items']))
                Card(
                  child: ListTile(
                    title: Text('${x['title']}'),
                    subtitle: Text(['${x['doc_code']}, ${d.categories[x['category']]}', if (x['document_date'] != null) date(x['document_date'] as String), d.ocrStates[x['ocr_state']] ?? ''].join('\n')),
                    trailing: const Icon(Icons.chevron_right),
                    onTap: () => open(context, DocumentView(x['id'] as String)),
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

/// Reads a document inside the app. Pages are pictures from the server and are never saved on the phone.
class DocumentView extends ConsumerWidget {
  const DocumentView(this.id, {super.key});
  final String id;

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final session = ref.watch(sessionProvider).value;
    if (session?.definitions == null) return const Scaffold();
    final d = session!.definitions!;
    return AppPage(
      title: 'Document',
      child: Loaded('/documents/$id', (context, x) {
        final version = jsonList(x['versions']).first;
        final pages = version['pages'] as int? ?? jsonList(version['files']).length;
        return [
          Text('${x['title']}', style: Theme.of(context).textTheme.titleLarge),
          Section(children: [
            Labelled('Code', '${x['doc_code']}'),
            Labelled('Kind', d.categories[x['category']] ?? ''),
            if (x['document_date'] != null) Labelled('Date on the document', date(x['document_date'] as String)),
            Labelled('Who can see it', d.visibility[x['visibility']] ?? ''),
            Labelled('Text', '${d.ocrStates[x['ocr_state']] ?? ''}. Text read by the computer is never used until a person has checked it.'),
            Labelled('Version', '${version['version']}, added by ${version['uploaded_by']} on ${moment(version['uploaded_at'] as String)}'),
          ]),
          if (x['approved_text'] != null) Section(title: 'Checked text', children: [SelectableText('${x['approved_text']}')]),
          if (jsonList(version['files']).first['mime_type'] == 'text/plain')
            PageText('/documents/$id/download?version=${version['version']}&page=1')
          else
            for (var p = 1; p <= pages; p++) PagePicture('/documents/$id/download?version=${version['version']}&page=$p&preview=1', p),
          if (jsonList(x['comments']).isNotEmpty) Section(title: 'Comments', children: [for (final c in jsonList(x['comments'])) Labelled('${c['by']}, ${moment(c['at'] as String)}', '${c['text']}')]),
          if (session.user.can('documents.upload'))
            OutlinedButton(
              onPressed: () async {
                final text = TextEditingController();
                final ok = await showDialog<bool>(context: context, builder: (c) => AlertDialog(title: const Text('Comment'), content: TextField(controller: text, autofocus: true, maxLength: 1000, maxLines: 4), actions: [TextButton(onPressed: () => Navigator.pop(c), child: const Text('Cancel')), FilledButton(onPressed: () => Navigator.pop(c, true), child: const Text('Add'))]));
                if (ok != true) return;
                try {
                  await ref.read(apiProvider).post('/documents/$id/notes', {'text': text.text});
                  ref.invalidate(readProvider('/documents/$id'));
                } catch (e) {
                  if (context.mounted) say(context, e);
                }
              },
              child: const Text('Add a comment'),
            ),
        ];
      }),
    );
  }
}

class PageText extends ConsumerWidget {
  const PageText(this.path, {super.key});
  final String path;
  @override
  Widget build(BuildContext context, WidgetRef ref) => Section(title: 'Original', children: [
        switch (ref.watch(imageProvider(path))) {
          AsyncData(:final value) => SelectableText(utf8.decode(value, allowMalformed: true)),
          AsyncError(:final error) => Text('$error'),
          _ => const Center(child: CircularProgressIndicator()),
        },
      ]);
}

class PagePicture extends ConsumerWidget {
  const PagePicture(this.path, this.number, {super.key});
  final String path;
  final int number;

  @override
  Widget build(BuildContext context, WidgetRef ref) => Card(
        child: Padding(
          padding: const EdgeInsets.all(8),
          child: switch (ref.watch(imageProvider(path))) {
            AsyncData(:final value) => InteractiveViewer(maxScale: 6, child: Image.memory(value, semanticLabel: 'Page $number', errorBuilder: (_, _, _) => Text('Page $number cannot be shown here. Open it on the website.'))),
            AsyncError(:final error) => Text(error is OfflineError ? '$error' : 'Page $number has no picture. Open the original on the website.'),
            _ => const Padding(padding: EdgeInsets.all(40), child: Center(child: CircularProgressIndicator())),
          },
        ),
      );
}

/// The extension that matches the real content of a picture.
String pictureExtension(Uint8List b) => b.length > 3 && b[0] == 0x89 && b[1] == 0x50 ? 'png' : b.length > 11 && b[0] == 0x52 && b[8] == 0x57 ? 'webp' : 'jpg';

/// Photographs, chosen files or a typed note, sent as one document.
class CaptureScreen extends ConsumerStatefulWidget {
  const CaptureScreen({super.key, this.note = false});
  final bool note;
  @override
  ConsumerState<CaptureScreen> createState() => _CaptureScreenState();
}

class _CaptureScreenState extends ConsumerState<CaptureScreen> {
  final _title = TextEditingController(), _notes = TextEditingController(), _text = TextEditingController();
  final _picker = ImagePicker();
  final List<UploadFile> _files = [];
  String _category = 'minutes', _visibility = 'officers', _date = '', _error = '';
  bool _busy = false;

  @override
  void initState() {
    super.initState();
    if (Platform.isAndroid) _recover();
  }

  @override
  void dispose() {
    for (final c in [_title, _notes, _text]) {
      c.dispose();
    }
    super.dispose();
  }

  /// Android may close the app while the camera is open. The picture is handed over afterwards.
  Future<void> _recover() async {
    final lost = await _picker.retrieveLostData();
    for (final f in lost.files ?? <XFile>[]) {
      await _addPicture(f);
    }
  }

  Future<void> _addPicture(XFile f) async {
    final bytes = await f.readAsBytes();
    // The camera's own copy is not encrypted, so it does not stay.
    try {
      await File(f.path).delete();
    } on FileSystemException {
      // Already gone.
    }
    if (mounted) setState(() => _files.add(UploadFile('page.${pictureExtension(bytes)}', bytes)));
  }

  Future<void> _try(Future<void> Function() work) async {
    try {
      await work();
    } catch (_) {
      if (mounted) say(context, 'The camera or files could not be opened. Check the app permissions.');
    }
  }

  Future<void> _choose() async {
    final chosen = await FilePicker.pickFiles(type: FileType.custom, allowedExtensions: ['pdf', 'docx', 'jpg', 'jpeg', 'png', 'webp', 'txt']);
    for (final f in chosen) {
      final bytes = await f.xFile.readAsBytes();
      setState(() => _files.add(UploadFile(f.name, bytes)));
    }
    await FilePicker.clearTemporaryFiles();
  }

  bool _isPicture(UploadFile f) => RegExp(r'\.(jpe?g|png|webp)$', caseSensitive: false).hasMatch(f.name);

  Future<void> _crop(int i) async {
    final cropped = await open<Uint8List>(context, CropScreen(_files[i].bytes));
    if (cropped != null) setState(() => _files[i] = UploadFile('page.${pictureExtension(cropped)}', cropped));
  }

  Future<void> _send() async {
    if (widget.note && _text.text.trim() != '') {
      _files
        ..clear()
        ..add(UploadFile('note.txt', utf8.encode('${_title.text.trim()}\n\n${_text.text.trim()}\n')));
    }
    final problem = _title.text.trim() == '' ? 'Enter a title.' : _files.isEmpty ? (widget.note ? 'Write something first.' : 'Add a picture or file.') : _files.length > 1 && !_files.every(_isPicture) ? 'Send several files together only when all are pictures of one document.' : _files.any((f) => f.bytes.length > 20 * 1024 * 1024) ? 'Each file can be at most 20 MB.' : '';
    if (problem != '') return setState(() => _error = problem);
    setState(() { _busy = true; _error = ''; });
    final names = [for (final (i, f) in _files.indexed) UploadFile(_isPicture(f) ? 'page-${i + 1}.${f.name.split('.').last}' : f.name, f.bytes)];
    final sent = await ref.read(draftsProvider.notifier).add(title: _title.text.trim(), path: '/documents', files: names, fields: {'title': _title.text.trim(), 'category': _category, 'visibility': _visibility, 'document_date': _date, 'notes': _notes.text.trim(), 'source_quality': 'unverified'});
    if (!mounted) return;
    say(context, sent == null ? 'Kept on this phone. See Drafts for what happens next.' : 'Saved on the server as ${sent['doc_code']}. The text will be read and then needs checking.');
    ref.invalidate(readProvider);
    Navigator.pop(context);
  }

  @override
  Widget build(BuildContext context) {
    final d = ref.watch(sessionProvider).value?.definitions;
    if (d == null) return const Scaffold();
    final finance = ref.watch(sessionProvider).value!.user.can('finance.view');
    return AppPage(
      title: widget.note ? 'Write a note' : 'Add document',
      child: ListView(padding: const EdgeInsets.fromLTRB(12, 12, 12, 40), children: [
        if (!widget.note) ...[
          Wrap(spacing: 8, runSpacing: 8, children: [
            FilledButton.icon(icon: const Icon(Icons.photo_camera), label: const Text('Camera'), onPressed: () => _try(() async {
                  final f = await _picker.pickImage(source: ImageSource.camera, maxWidth: 3000, maxHeight: 3000, imageQuality: 88);
                  if (f != null) await _addPicture(f);
                })),
            OutlinedButton.icon(icon: const Icon(Icons.photo_library_outlined), label: const Text('Gallery'), onPressed: () => _try(() async {
                  for (final f in await _picker.pickMultiImage(maxWidth: 3000, maxHeight: 3000, imageQuality: 88)) {
                    await _addPicture(f);
                  }
                })),
            OutlinedButton.icon(icon: const Icon(Icons.attach_file), label: const Text('File'), onPressed: () => _try(_choose)),
          ]),
          if (_files.isNotEmpty)
            ReorderableListView(
              shrinkWrap: true,
              physics: const NeverScrollableScrollPhysics(),
              onReorderItem: (from, to) => setState(() => _files.insert(to, _files.removeAt(from))),
              children: [
                for (final (i, f) in _files.indexed)
                  ListTile(
                    key: ObjectKey(f),
                    leading: _isPicture(f) ? Image.memory(f.bytes, width: 48, height: 64, fit: BoxFit.cover, cacheWidth: 144) : const Icon(Icons.description_outlined),
                    title: Text(_isPicture(f) ? 'Page ${i + 1}' : f.name),
                    subtitle: _files.length > 1 ? const Text('Hold and drag to change the order') : null,
                    trailing: Row(mainAxisSize: MainAxisSize.min, children: [
                      if (_isPicture(f)) IconButton(tooltip: 'Crop page ${i + 1}', icon: const Icon(Icons.crop), onPressed: () => _crop(i)),
                      IconButton(tooltip: 'Remove page ${i + 1}', icon: const Icon(Icons.delete_outline), onPressed: () => setState(() => _files.removeAt(i))),
                    ]),
                  ),
              ],
            ),
          const SizedBox(height: 16),
        ],
        TextField(key: const Key('title'), controller: _title, maxLength: 200, decoration: const InputDecoration(labelText: 'Title')),
        if (widget.note) Padding(padding: const EdgeInsets.only(bottom: 14), child: TextField(key: const Key('text'), controller: _text, minLines: 6, maxLines: 20, decoration: const InputDecoration(labelText: 'Note', alignLabelWithHint: true))),
        DropdownButtonFormField<String>(initialValue: _category, decoration: const InputDecoration(labelText: 'Kind of document'), items: [for (final c in d.categories.entries) DropdownMenuItem(value: c.key, child: Text(c.value))], onChanged: (c) => _category = c!),
        const SizedBox(height: 14),
        FieldDate(label: 'Date on the document', value: _date, onChanged: (v) => setState(() => _date = v)),
        const SizedBox(height: 14),
        DropdownButtonFormField<String>(
          initialValue: _visibility,
          decoration: const InputDecoration(labelText: 'Who can see it'),
          items: [for (final v in d.visibility.entries) if (v.key != 'member' && (finance || v.key != 'finance')) DropdownMenuItem(value: v.key, child: Text(v.value))],
          onChanged: (v) => _visibility = v!,
        ),
        const SizedBox(height: 14),
        if (!widget.note) TextField(controller: _notes, minLines: 2, maxLines: 5, decoration: const InputDecoration(labelText: 'Notes (optional)')),
        if (_error != '') Padding(padding: const EdgeInsets.only(top: 12), child: Text(_error, style: TextStyle(color: Theme.of(context).colorScheme.error))),
        const SizedBox(height: 16),
        FilledButton(onPressed: _busy ? null : _send, child: Text(_busy ? 'Sending…' : 'Send')),
        const SizedBox(height: 8),
        const Text('Without a connection it is kept encrypted on this phone and sent later. It is not a group record until the server has it.'),
      ]),
    );
  }
}

class FieldDate extends StatelessWidget {
  const FieldDate({super.key, required this.label, required this.value, required this.onChanged});
  final String label, value;
  final ValueChanged<String> onChanged;
  @override
  Widget build(BuildContext context) => InkWell(
        onTap: () async {
          final d = await showDatePicker(context: context, initialDate: DateTime.tryParse(value) ?? DateTime.now(), firstDate: DateTime(2000), lastDate: DateTime.now());
          if (d != null) onChanged(d.toIso8601String().substring(0, 10));
        },
        child: InputDecorator(isEmpty: value == '', decoration: InputDecoration(labelText: '$label (optional)', suffixIcon: const Icon(Icons.event)), child: Text(date(value))),
      );
}

class CropScreen extends StatefulWidget {
  const CropScreen(this.image, {super.key});
  final Uint8List image;
  @override
  State<CropScreen> createState() => _CropScreenState();
}

class _CropScreenState extends State<CropScreen> {
  final _controller = CropController();
  bool _busy = false;
  @override
  Widget build(BuildContext context) => AppPage(
        title: 'Crop',
        actions: [
          TextButton(
            onPressed: _busy
                ? null
                : () {
                    setState(() => _busy = true);
                    _controller.crop();
                  },
            child: Text(_busy ? 'Wait…' : 'Done', style: const TextStyle(color: Colors.white)),
          ),
        ],
        child: Crop(
          image: widget.image,
          controller: _controller,
          progressIndicator: const CircularProgressIndicator(),
          onCropped: (result) {
            if (result is CropSuccess) {
              Navigator.pop(context, result.croppedImage);
            } else {
              setState(() => _busy = false);
              say(context, 'This picture could not be cropped.');
            }
          },
        ),
      );
}
