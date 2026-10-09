import '../../../core/network/paginated.dart';

class AuditEntry {
  const AuditEntry({
    required this.id,
    required this.event,
    required this.summary,
    required this.createdAt,
    this.actor,
    this.storeName,
    this.subjectType,
    this.subjectId,
    this.oldValues = const {},
    this.newValues = const {},
    this.context = const {},
    this.ipAddress,
  });

  factory AuditEntry.fromJson(Map<String, dynamic> json) {
    Map<String, dynamic> map(Object? v) =>
        v is Map<String, dynamic> ? v : const {};
    final subject = json['subject'] as Map<String, dynamic>?;
    return AuditEntry(
      id: json['id'] as int,
      event: json['event'] as String,
      summary: json['summary'] as String,
      createdAt: DateTime.parse(json['created_at'] as String).toLocal(),
      actor: (json['actor'] as Map<String, dynamic>?)?['label'] as String?,
      storeName: (json['store'] as Map<String, dynamic>?)?['name'] as String?,
      subjectType: subject?['type'] as String?,
      subjectId: subject?['id'] as int?,
      oldValues: map(json['old_values']),
      newValues: map(json['new_values']),
      context: map(json['context']),
      ipAddress: json['ip_address'] as String?,
    );
  }

  final int id;
  final String event;
  final String summary;
  final DateTime createdAt;
  final String? actor;
  final String? storeName;
  final String? subjectType;
  final int? subjectId;
  final Map<String, dynamic> oldValues;
  final Map<String, dynamic> newValues;
  final Map<String, dynamic> context;
  final String? ipAddress;
}

class AuditEventOption {
  const AuditEventOption(this.value, this.label);
  final String value;
  final String label;
}

abstract class AuditRepository {
  Future<Paginated<AuditEntry>> list({String? query, String? event, int page});
  Future<List<AuditEventOption>> events();
}
