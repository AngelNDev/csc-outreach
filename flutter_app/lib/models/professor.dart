class Professor {
  final String id;
  final String university;
  final String professor;
  final String position;
  final String research;
  final String email;
  final bool emailUnverified;
  final bool sent;
  final bool followupSent;
  final bool rejected;
  final bool accepted;
  final String? error;
  final String? sentAt;
  final String? followupAt;
  final String country;
  final String profile;
  final String source;
  final String status;

  const Professor({
    required this.id,
    required this.university,
    required this.professor,
    required this.position,
    required this.research,
    required this.email,
    required this.emailUnverified,
    required this.sent,
    required this.followupSent,
    required this.rejected,
    required this.accepted,
    required this.error,
    required this.sentAt,
    required this.followupAt,
    required this.country,
    required this.profile,
    required this.source,
    required this.status,
  });

  factory Professor.fromJson(Map<String, dynamic> j) {
    bool b(dynamic v) => v == true || v == 1 || v == '1';
    String s(dynamic v) => (v ?? '').toString();
    return Professor(
      id: s(j['id']),
      university: s(j['university']),
      professor: s(j['professor']),
      position: s(j['position']),
      research: s(j['research']),
      email: s(j['email']),
      emailUnverified: b(j['email_unverified']),
      sent: b(j['sent']),
      followupSent: b(j['followup_sent']),
      rejected: b(j['rejected']),
      accepted: b(j['accepted']),
      error: j['error']?.toString(),
      sentAt: j['sent_at']?.toString(),
      followupAt: j['followup_at']?.toString(),
      country: s(j['country']),
      profile: s(j['profile']),
      source: s(j['source']),
      status: s(j['status']),
    );
  }

  String get displayName => professor.isEmpty ? '(Unknown professor)' : professor;

  String get statusLabel {
    if (accepted) return 'Accepted';
    if (rejected) return 'Rejected';
    if (error != null && error!.isNotEmpty) return 'Error';
    if (sent && followupSent) return 'Follow-up sent';
    if (sent) return 'Sent';
    return 'Not sent';
  }

  Professor copyWith({
    bool? sent,
    bool? followupSent,
    bool? rejected,
    bool? accepted,
    String? error,
    String? sentAt,
    String? followupAt,
  }) {
    return Professor(
      id: id,
      university: university,
      professor: professor,
      position: position,
      research: research,
      email: email,
      emailUnverified: emailUnverified,
      sent: sent ?? this.sent,
      followupSent: followupSent ?? this.followupSent,
      rejected: rejected ?? this.rejected,
      accepted: accepted ?? this.accepted,
      error: error ?? this.error,
      sentAt: sentAt ?? this.sentAt,
      followupAt: followupAt ?? this.followupAt,
      country: country,
      profile: profile,
      source: source,
      status: status,
    );
  }
}

class ProfessorsPage {
  final List<Professor> items;
  final bool more;
  final int total;
  final int loaded;
  final int offset;

  const ProfessorsPage({
    required this.items,
    required this.more,
    required this.total,
    required this.loaded,
    required this.offset,
  });
}

class DashboardStats {
  final int universities;
  final int total;

  const DashboardStats({required this.universities, required this.total});

  factory DashboardStats.fromJson(Map<String, dynamic> j) {
    int n(dynamic v) => v is int ? v : int.tryParse('${v ?? 0}') ?? 0;
    return DashboardStats(
      universities: n(j['universities']),
      total: n(j['total']),
    );
  }
}

class QuotaStatus {
  final int sentToday;
  final int limit;
  final int remaining;
  final String day;
  final String timezone;

  const QuotaStatus({
    required this.sentToday,
    required this.limit,
    required this.remaining,
    required this.day,
    required this.timezone,
  });

  factory QuotaStatus.fromJson(Map<String, dynamic> j) {
    int n(dynamic v) => v is int ? v : int.tryParse('${v ?? 0}') ?? 0;
    return QuotaStatus(
      sentToday: n(j['sent_today']),
      limit: n(j['limit']),
      remaining: n(j['remaining']),
      day: (j['day'] ?? '').toString(),
      timezone: (j['timezone'] ?? '').toString(),
    );
  }
}
