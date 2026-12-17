import 'package:flutter/material.dart';
import '../theme/app_theme.dart';

class PreviewSheet extends StatelessWidget {
  final String title;
  final String subject;
  final String body;
  final List<String> attachments;
  final VoidCallback? onSend;
  final String sendLabel;
  final bool sending;

  const PreviewSheet({
    super.key,
    required this.title,
    required this.subject,
    required this.body,
    required this.attachments,
    this.onSend,
    this.sendLabel = 'Send now',
    this.sending = false,
  });

  static Future<void> show(
    BuildContext context, {
    required String title,
    required String subject,
    required String body,
    required List<String> attachments,
    VoidCallback? onSend,
    String sendLabel = 'Send now',
  }) {
    return showModalBottomSheet<void>(
      context: context,
      isScrollControlled: true,
      useSafeArea: true,
      backgroundColor: AppColors.surface,
      shape: const RoundedRectangleBorder(
        borderRadius: BorderRadius.vertical(top: Radius.circular(20)),
      ),
      builder: (ctx) {
        return DraggableScrollableSheet(
          expand: false,
          initialChildSize: 0.85,
          minChildSize: 0.5,
          maxChildSize: 0.95,
          builder: (context, scrollController) {
            return _PreviewSheetBody(
              title: title,
              subject: subject,
              body: body,
              attachments: attachments,
              onSend: onSend,
              sendLabel: sendLabel,
              scrollController: scrollController,
            );
          },
        );
      },
    );
  }

  @override
  Widget build(BuildContext context) {
    // Not used directly; use PreviewSheet.show.
    return const SizedBox.shrink();
  }
}

class _PreviewSheetBody extends StatefulWidget {
  final String title;
  final String subject;
  final String body;
  final List<String> attachments;
  final VoidCallback? onSend;
  final String sendLabel;
  final ScrollController scrollController;

  const _PreviewSheetBody({
    required this.title,
    required this.subject,
    required this.body,
    required this.attachments,
    required this.onSend,
    required this.sendLabel,
    required this.scrollController,
  });

  @override
  State<_PreviewSheetBody> createState() => _PreviewSheetBodyState();
}

class _PreviewSheetBodyState extends State<_PreviewSheetBody> {
  bool _sending = false;

  @override
  Widget build(BuildContext context) {
    return Padding(
      padding: const EdgeInsets.fromLTRB(20, 10, 20, 20),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Center(
            child: Container(
              width: 40,
              height: 4,
              margin: const EdgeInsets.only(bottom: 14),
              decoration: BoxDecoration(
                color: AppColors.border,
                borderRadius: BorderRadius.circular(4),
              ),
            ),
          ),
          Row(
            children: [
              Expanded(
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Text(widget.title,
                        style: const TextStyle(fontSize: 18, fontWeight: FontWeight.w800, color: AppColors.text)),
                    const SizedBox(height: 2),
                    const Text('Review before sending', style: TextStyle(fontSize: 12, color: AppColors.muted)),
                  ],
                ),
              ),
              IconButton(
                onPressed: () => Navigator.of(context).pop(),
                icon: const Icon(Icons.close),
                tooltip: 'Close',
              ),
            ],
          ),
          const SizedBox(height: 10),
          Expanded(
            child: ListView(
              controller: widget.scrollController,
              children: [
                const _Label('Subject'),
                const SizedBox(height: 6),
                Container(
                  width: double.infinity,
                  padding: const EdgeInsets.all(12),
                  decoration: BoxDecoration(
                    color: AppColors.surfaceAlt,
                    borderRadius: BorderRadius.circular(10),
                    border: Border.all(color: AppColors.border),
                  ),
                  child: Text(widget.subject.isEmpty ? '(No subject)' : widget.subject,
                      style: const TextStyle(fontSize: 14, fontWeight: FontWeight.w600, color: AppColors.text)),
                ),
                const SizedBox(height: 14),
                const _Label('Attachments'),
                const SizedBox(height: 6),
                if (widget.attachments.isEmpty)
                  const Text('No attachments', style: TextStyle(fontSize: 13, color: AppColors.muted))
                else
                  Wrap(
                    spacing: 8,
                    runSpacing: 8,
                    children: widget.attachments
                        .map((a) => Container(
                              padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 7),
                              decoration: BoxDecoration(
                                color: AppColors.surfaceAlt,
                                borderRadius: BorderRadius.circular(8),
                                border: Border.all(color: AppColors.border),
                              ),
                              child: Row(
                                mainAxisSize: MainAxisSize.min,
                                children: [
                                  const Icon(Icons.attach_file, size: 14, color: AppColors.muted),
                                  const SizedBox(width: 6),
                                  Flexible(
                                    child: Text(a,
                                        overflow: TextOverflow.ellipsis,
                                        style: const TextStyle(fontSize: 12, color: AppColors.text)),
                                  ),
                                ],
                              ),
                            ))
                        .toList(),
                  ),
                const SizedBox(height: 14),
                const _Label('Message'),
                const SizedBox(height: 6),
                Container(
                  width: double.infinity,
                  padding: const EdgeInsets.all(14),
                  decoration: BoxDecoration(
                    color: AppColors.surface,
                    borderRadius: BorderRadius.circular(10),
                    border: Border.all(color: AppColors.border),
                  ),
                  child: SelectableText(
                    widget.body.isEmpty ? '(Empty message)' : widget.body,
                    style: const TextStyle(fontSize: 13.5, color: AppColors.text, height: 1.55),
                  ),
                ),
              ],
            ),
          ),
          const SizedBox(height: 12),
          Row(
            children: [
              Expanded(
                child: OutlinedButton(
                  onPressed: _sending ? null : () => Navigator.of(context).pop(),
                  child: const Text('Close'),
                ),
              ),
              if (widget.onSend != null) ...[
                const SizedBox(width: 10),
                Expanded(
                  child: ElevatedButton.icon(
                    onPressed: _sending
                        ? null
                        : () async {
                            setState(() => _sending = true);
                            widget.onSend!();
                          },
                    icon: _sending
                        ? const SizedBox(width: 14, height: 14, child: CircularProgressIndicator(strokeWidth: 2, color: Colors.white))
                        : const Icon(Icons.send_outlined, size: 16),
                    label: Text(widget.sendLabel),
                  ),
                ),
              ],
            ],
          ),
        ],
      ),
    );
  }
}

class _Label extends StatelessWidget {
  final String text;
  const _Label(this.text);
  @override
  Widget build(BuildContext context) {
    return Text(
      text.toUpperCase(),
      style: const TextStyle(fontSize: 11, fontWeight: FontWeight.w700, color: AppColors.muted, letterSpacing: 0.6),
    );
  }
}
