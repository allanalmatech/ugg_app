typedef Json = Map<String, dynamic>;

List<Json> jsonList(Object? value) => [for (final item in value as List? ?? []) (item as Map).cast<String, dynamic>()];

/// Another record that a field points to.
class Reference {
  const Reference(this.id, this.label);
  static Reference? from(Object? json) => json is Map ? Reference(json['id'] as String?, json['label'] as String? ?? '') : null;
  final String? id;
  final String label;
}

class User {
  User(Json j)
      : id = j['id'] as String,
        name = j['name'] as String,
        mustChangePassword = j['must_change_password'] as bool,
        member = Reference.from(j['member']),
        permissions = {...(j['permissions'] as List).cast<String>()};
  final String id;
  final String name;
  final bool mustChangePassword;
  final Reference? member;
  final Set<String> permissions;
  bool can(String permission) => permissions.contains(permission);
}

/// One field, as described by the server.
class FieldInfo {
  FieldInfo(Json j)
      : name = j['name'] as String,
        label = j['label'] as String,
        type = j['type'] as String,
        reference = j['reference'] as String?,
        required = j['required'] as bool? ?? false,
        hint = j['hint'] as String? ?? '',
        defaultValue = j['default']?.toString(),
        options = switch (j['options']) {
          final Map m => {for (final e in m.entries) '${e.key}': '${e.value}'},
          final List l => {for (final o in l) '${(o as Map)['value']}': '${o['label']}'},
          _ => const {},
        };
  final String name, label, type, hint;
  final String? reference, defaultValue;
  final bool required;
  final Map<String, String> options;

  /// Readable text for a value from the API.
  String show(Object? value) {
    if (value == null || value == '') return '';
    return switch (type) {
      'reference' => Reference.from(value)?.label ?? '',
      'money' => money('$value'),
      'date' => date('$value'),
      'bool' => value == true ? 'Yes' : 'No',
      'select' => options['$value'] ?? '$value',
      _ => '$value',
    };
  }

  /// The value as the form sends it back.
  String input(Object? value) => type == 'reference' ? Reference.from(value)?.id ?? '' : value == true ? '1' : value == false ? '0' : '${value ?? ''}';
}

class LineInfo {
  LineInfo(Json j) : name = j['name'] as String, label = j['label'] as String, fields = [for (final f in jsonList(j['fields'])) FieldInfo(f)];
  final String name, label;
  final List<FieldInfo> fields;
}

/// A kind of record: its address, labels and columns.
class RecordKind {
  RecordKind(Json j)
      : type = j['type'] as String,
        path = j['path'] as String,
        label = j['label'] as String,
        plural = j['plural'] as String,
        section = j['section'] as String,
        intro = j['intro'] as String,
        searchable = j['searchable'] as bool,
        workflow = j['workflow'] as bool,
        canAdd = j['can_add'] as bool,
        columns = (j['columns'] as List).cast<String>(),
        fields = [for (final f in jsonList(j['fields'])) FieldInfo(f)],
        lines = [for (final l in jsonList(j['lines'])) LineInfo(l)];
  final String type, path, label, plural, section, intro;
  final bool searchable, workflow, canAdd;
  final List<String> columns;
  final List<FieldInfo> fields;
  final List<LineInfo> lines;
}

class Definitions {
  Definitions(Json j)
      : kinds = {for (final k in jsonList(j['items'])) k['type'] as String: RecordKind(k)},
        statuses = _texts(j['statuses']),
        categories = _texts(j['document_categories']),
        visibility = _texts(j['document_visibility']),
        visibilityChoices = {...(j['document_visibility_choices'] as List).cast<String>()},
        ocrStates = _texts(j['ocr_states']);
  static Map<String, String> _texts(Object? j) => {for (final e in (j as Map).entries) '${e.key}': '${e.value}'};
  final Map<String, RecordKind> kinds;

  /// The part of [visibility] this person may choose when adding a document.
  final Set<String> visibilityChoices;
  final Map<String, String> statuses, categories, visibility, ocrStates;
}

/// "1739007.27" becomes "1,739,007.27" and "330000.00" becomes "330,000". No floating point is involved.
String money(String text) {
  final negative = text.startsWith('-');
  final parts = text.replaceFirst('-', '').split('.');
  final whole = parts[0].replaceAllMapped(RegExp(r'\B(?=(\d{3})+$)'), (_) => ',');
  final cents = parts.length > 1 && parts[1] != '00' ? '.${parts[1]}' : '';
  return '${negative ? '-' : ''}$whole$cents';
}

const _months = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];

/// "2026-12-27" becomes "27 Dec 2026".
String date(String text) {
  final d = DateTime.tryParse(text);
  return d == null ? text : '${d.day} ${_months[d.month - 1]} ${d.year}';
}

/// A UTC time from the server, in the phone's own time zone.
String moment(String text) {
  final d = DateTime.tryParse(text)?.toLocal();
  return d == null ? text : '${d.day} ${_months[d.month - 1]} ${d.year}, ${'${d.hour}'.padLeft(2, '0')}:${'${d.minute}'.padLeft(2, '0')}';
}
