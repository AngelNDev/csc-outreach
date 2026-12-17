import 'package:flutter/material.dart';
import '../models/professor.dart';
import '../theme/app_theme.dart';

class ProfessorCard extends StatelessWidget {
  final Professor professor;
  final VoidCallback onPreview;
  final VoidCallback onSend;
  final VoidCallback onPreviewFollowup;
  final VoidCallback onSendFollowup;
  final VoidCallback onMarkAccepted;
  final VoidCallback onMarkRejected;
  final VoidCallback onResetStatus;
  final VoidCallback? onOpenProfile;
  final bool busy;

  const ProfessorCard({
    super.key,
    required this.professor,
    required this.onPreview,
    required this.onSend,
    required this.onPreviewFollowup,
    required this.onSendFollowup,
    required this.onMarkAccepted,
    required this.onMarkRejected,
    required this.onResetStatus,
    this.onOpenProfile,
    this.busy = false,
  });

  Color get _statusColor {
    if (professor.accepted) return AppColors.success;
    if (professor.rejected) return AppColors.danger;
    if (professor.error != null && professor.error!.isNotEmpty) return AppColors.warn;
    if (professor.sent) return AppColors.blue;
    return AppColors.muted;
  }

  Color get _statusBg {
    if (professor.accepted) return AppColors.successSoft;
    if (professor.rejected) return AppColors.dangerSoft;
    if (professor.error != null && professor.error!.isNotEmpty) return AppColors.warnSoft;
    if (professor.sent) return AppColors.blueSoft;
    return AppColors.surfaceAlt;
  }

  @override
  Widget build(BuildContext context) {
    final p = professor;
    final canSend = p.email.isNotEmpty && !p.accepted && !p.rejected && !busy;
    final canFollowup = p.sent && !p.followupSent && !p.accepted && !p.rejected && p.email.isNotEmpty && !busy;
    return Card(
      child: Padding(
        padding: const EdgeInsets.all(16),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Row(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Expanded(
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      Text(
                        p.displayName,
                        style: const TextStyle(
                          fontSize: 16,
                          fontWeight: FontWeight.w700,
                          color: AppColors.text,
                          height: 1.25,
                        ),
                      ),
                      const SizedBox(height: 4),
                      Text(
                        p.university.isEmpty ? 'Unknown university' : p.university,
                        style: const TextStyle(fontSize: 13, color: AppColors.muted, fontWeight: FontWeight.w500),
                      ),
                    ],
                  ),
                ),
                const SizedBox(width: 8),
                _StatusBadge(label: p.statusLabel, color: _statusColor, bg: _statusBg),
              ],
            ),
            const SizedBox(height: 12),
            if (p.position.isNotEmpty) _MetaRow(icon: Icons.badge_outlined, text: p.position),
            if (p.email.isNotEmpty)
              _MetaRow(
                icon: Icons.email_outlined,
                text: p.emailUnverified ? '${p.email} (unverified)' : p.email,
              ),
            if (p.research.isNotEmpty)
              _MetaRow(icon: Icons.science_outlined, text: p.research, maxLines: 3),
            if (p.error != null && p.error!.isNotEmpty) ...[
              const SizedBox(height: 8),
              Container(
                width: double.infinity,
                padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 8),
                decoration: BoxDecoration(
                  color: AppColors.warnSoft,
                  borderRadius: BorderRadius.circular(8),
                  border: Border.all(color: const Color(0xFFF5D9A8)),
                ),
                child: Text(
                  p.error!,
                  style: const TextStyle(fontSize: 12, color: AppColors.warn, height: 1.35),
                ),
              ),
            ],
            const SizedBox(height: 14),
            const Divider(height: 1),
            const SizedBox(height: 12),
            Wrap(
              spacing: 8,
              runSpacing: 8,
              children: [
                OutlinedButton.icon(
                  onPressed: busy ? null : onPreview,
                  icon: const Icon(Icons.visibility_outlined, size: 16),
                  label: const Text('Preview'),
                ),
                ElevatedButton.icon(
                  onPressed: canSend ? onSend : null,
                  icon: busy
                      ? const SizedBox(width: 14, height: 14, child: CircularProgressIndicator(strokeWidth: 2, color: Colors.white))
                      : const Icon(Icons.send_outlined, size: 16),
                  label: Text(p.sent ? 'Resend' : 'Send'),
                ),
                if (p.sent)
                  OutlinedButton.icon(
                    onPressed: busy ? null : onPreviewFollowup,
                    icon: const Icon(Icons.reply_outlined, size: 16),
                    label: const Text('Follow-up'),
                  ),
                if (canFollowup)
                  TextButton.icon(
                    onPressed: onSendFollowup,
                    icon: const Icon(Icons.send_outlined, size: 16),
                    label: const Text('Send follow-up'),
                  ),
              ],
            ),
            const SizedBox(height: 6),
            Row(
              children: [
                const Text('Mark:', style: TextStyle(fontSize: 11, color: AppColors.muted, fontWeight: FontWeight.w600)),
                const SizedBox(width: 4),
                _SmallAction(label: 'Accepted', onTap: busy ? null : onMarkAccepted, color: AppColors.success),
                _SmallAction(label: 'Rejected', onTap: busy ? null : onMarkRejected, color: AppColors.danger),
                _SmallAction(label: 'Reset', onTap: busy ? null : onResetStatus, color: AppColors.muted),
                const Spacer(),
                if (p.profile.isNotEmpty)
                  InkWell(
                    onTap: onOpenProfile,
                    borderRadius: BorderRadius.circular(6),
                    child: const Padding(
                      padding: EdgeInsets.symmetric(horizontal: 8, vertical: 6),
                      child: Text(
                        'Open profile',
                        style: TextStyle(fontSize: 11, fontWeight: FontWeight.w600, color: AppColors.blue),
                      ),
                    ),
                  ),
              ],
            ),
          ],
        ),
      ),
    );
  }
}

class _StatusBadge extends StatelessWidget {
  final String label;
  final Color color;
  final Color bg;
  const _StatusBadge({required this.label, required this.color, required this.bg});

  @override
  Widget build(BuildContext context) {
    return Container(
      padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 5),
      decoration: BoxDecoration(
        color: bg,
        borderRadius: BorderRadius.circular(20),
        border: Border.all(color: color.withOpacity(0.25)),
      ),
      child: Text(
        label,
        style: TextStyle(fontSize: 11, fontWeight: FontWeight.w700, color: color),
      ),
    );
  }
}

class _MetaRow extends StatelessWidget {
  final IconData icon;
  final String text;
  final int maxLines;
  const _MetaRow({required this.icon, required this.text, this.maxLines = 2});

  @override
  Widget build(BuildContext context) {
    return Padding(
      padding: const EdgeInsets.only(top: 6),
      child: Row(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Padding(
            padding: const EdgeInsets.only(top: 2),
            child: Icon(icon, size: 15, color: AppColors.muted),
          ),
          const SizedBox(width: 8),
          Expanded(
            child: Text(
              text,
              maxLines: maxLines,
              overflow: TextOverflow.ellipsis,
              style: const TextStyle(fontSize: 13, color: AppColors.text, height: 1.35),
            ),
          ),
        ],
      ),
    );
  }
}

class _SmallAction extends StatelessWidget {
  final String label;
  final VoidCallback? onTap;
  final Color color;
  const _SmallAction({required this.label, required this.onTap, required this.color});

  @override
  Widget build(BuildContext context) {
    return InkWell(
      onTap: onTap,
      borderRadius: BorderRadius.circular(6),
      child: Padding(
        padding: const EdgeInsets.symmetric(horizontal: 8, vertical: 6),
        child: Text(
          label,
          style: TextStyle(
            fontSize: 11,
            fontWeight: FontWeight.w600,
            color: onTap == null ? AppColors.muted.withOpacity(0.5) : color,
          ),
        ),
      ),
    );
  }
}



