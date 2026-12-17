import 'package:flutter/material.dart';
import 'package:url_launcher/url_launcher.dart';
import '../models/professor.dart';
import '../services/api_service.dart';
import '../theme/app_theme.dart';
import '../widgets/professor_card.dart';
import '../widgets/preview_sheet.dart';
import '../widgets/stat_tile.dart';
import 'login_screen.dart';

class DashboardScreen extends StatefulWidget {
  final ApiService? api;
  const DashboardScreen({super.key, this.api});

  @override
  State<DashboardScreen> createState() => _DashboardScreenState();
}

class _DashboardScreenState extends State<DashboardScreen> {
  ApiService? _api;
  bool _booting = true;
  String? _bootError;

  // Data
  DashboardStats? _stats;
  QuotaStatus? _quota;
  List<Professor> _items = [];
  List<String> _universities = [];
  bool _more = false;
  int _total = 0;
  int _offset = 0;

  // Filters
  String _filter = 'all';
  String _search = '';
  String _uni = '';
  String _sort = '';
  final String _region = 'all';
  final String _country = 'all';

  // UI state
  bool _loading = false;
  bool _loadingMore = false;
  String? _listError;
  final Set<String> _busyIds = {};
  final TextEditingController _searchCtrl = TextEditingController();
  final ScrollController _scrollCtrl = ScrollController();

  static const _filters = <Map<String, String>>[
    {'key': 'all', 'label': 'All'},
    {'key': 'unsent', 'label': 'Not sent'},
    {'key': 'sent', 'label': 'Sent'},
    {'key': 'followup', 'label': 'Follow-up due'},
    {'key': 'error', 'label': 'Errors'},
    {'key': 'accepted', 'label': 'Accepted'},
  ];

  static const _sorts = <Map<String, String>>[
    {'key': '', 'label': 'Default order'},
    {'key': 'name', 'label': 'Name A-Z'},
    {'key': 'name-desc', 'label': 'Name Z-A'},
    {'key': 'uni', 'label': 'University'},
    {'key': 'status', 'label': 'Status'},
  ];

  @override
  void initState() {
    super.initState();
    _init();
  }

  @override
  void dispose() {
    _searchCtrl.dispose();
    _scrollCtrl.dispose();
    super.dispose();
  }

  Future<void> _init() async {
    try {
      final api = widget.api ?? await ApiService.create();
      setState(() {
        _api = api;
        _booting = false;
      });
      await _refreshAll(reset: true);
    } catch (e) {
      if (e is AuthException) { _handleAuthError(e); return; }
      setState(() {
        _booting = false;
        _bootError = e.toString();
      });
    }
  }

  Future<void> _refreshAll({bool reset = false}) async {
    if (_api == null) return;
    await Future.wait([
      _loadStats(),
      _loadQuota(),
      _loadUniversities(),
      _loadList(reset: reset),
    ]);
  }

  Future<void> _loadStats() async {
    try {
      final s = await _api!.fetchStats();
      if (!mounted) return;
      setState(() => _stats = s);
    } catch (_) {
      // Non-fatal; keep existing stats.
    }
  }

  Future<void> _loadQuota() async {
    try {
      final q = await _api!.fetchQuota();
      if (!mounted) return;
      setState(() => _quota = q);
    } catch (_) {}
  }

  Future<void> _loadUniversities() async {
    try {
      final list = await _api!.fetchUniversities();
      if (!mounted) return;
      setState(() => _universities = list);
    } catch (_) {}
  }

  Future<void> _loadList({bool reset = false}) async {
    if (_api == null) return;
    if (reset) {
      setState(() {
        _loading = true;
        _listError = null;
        _offset = 0;
        _items = [];
        _more = false;
      });
    } else {
      setState(() {
        _loadingMore = true;
        _listError = null;
      });
    }
    try {
      final page = await _api!.fetchProfessors(
        filter: _filter,
        search: _search,
        uni: _uni,
        region: _region,
        country: _country,
        sort: _sort,
        offset: reset ? 0 : _offset,
      );
      if (!mounted) return;
      setState(() {
        if (reset) {
          _items = page.items;
        } else {
          final seen = _items.map((e) => e.id).toSet();
          _items = [..._items, ...page.items.where((e) => !seen.contains(e.id))];
        }
        _more = page.more;
        _total = page.total;
        _offset = _items.length;
        _loading = false;
        _loadingMore = false;
      });
    } catch (e) {
      if (e is AuthException) { _handleAuthError(e); return; }
      if (!mounted) return;
      setState(() {
        _loading = false;
        _loadingMore = false;
        _listError = e.toString();
      });
    }
  }

  void _snack(String msg, {bool error = false}) {
    if (!mounted) return;
    ScaffoldMessenger.of(context).showSnackBar(
      SnackBar(
        content: Text(msg),
        backgroundColor: error ? AppColors.danger : AppColors.primary,
        behavior: SnackBarBehavior.floating,
      ),
    );
  }

  Future<bool> _confirm(String title, String message, {String okLabel = 'Confirm', Color? okColor}) async {
    final result = await showDialog<bool>(
      context: context,
      builder: (ctx) => AlertDialog(
        title: Text(title),
        content: Text(message),
        actions: [
          TextButton(onPressed: () => Navigator.pop(ctx, false), child: const Text('Cancel')),
          ElevatedButton(
            style: okColor != null ? ElevatedButton.styleFrom(backgroundColor: okColor) : null,
            onPressed: () => Navigator.pop(ctx, true),
            child: Text(okLabel),
          ),
        ],
      ),
    );
    return result == true;
  }

  Future<void> _openPreview(Professor p) async {
    try {
      _setBusy(p.id, true);
      final data = await _api!.preview(p.id);
      if (!mounted) return;
      _setBusy(p.id, false);
      final attachments = (data['attachments'] as List? ?? []).map((e) => e.toString()).toList();
      await PreviewSheet.show(
        context,
        title: 'Email preview',
        subject: (data['subject'] ?? '').toString(),
        body: (data['body'] ?? '').toString(),
        attachments: attachments,
        sendLabel: p.sent ? 'Resend' : 'Send now',
        onSend: () async {
          Navigator.of(context).pop();
          await _send(p);
        },
      );
    } catch (e) {
      _setBusy(p.id, false);
      _snack(e.toString(), error: true);
    }
  }

  Future<void> _openFollowupPreview(Professor p) async {
    try {
      _setBusy(p.id, true);
      final data = await _api!.previewFollowup(p.id);
      if (!mounted) return;
      _setBusy(p.id, false);
      final attachments = (data['attachments'] as List? ?? []).map((e) => e.toString()).toList();
      await PreviewSheet.show(
        context,
        title: 'Follow-up preview',
        subject: (data['subject'] ?? '').toString(),
        body: (data['body'] ?? '').toString(),
        attachments: attachments,
        sendLabel: 'Send follow-up',
        onSend: () async {
          Navigator.of(context).pop();
          await _sendFollowup(p);
        },
      );
    } catch (e) {
      _setBusy(p.id, false);
      _snack(e.toString(), error: true);
    }
  }

  void _setBusy(String id, bool v) {
    if (!mounted) return;
    setState(() {
      if (v) {
        _busyIds.add(id);
      } else {
        _busyIds.remove(id);
      }
    });
  }

  Future<void> _send(Professor p) async {
    final ok = await _confirm(
      'Send email?',
      'Send outreach email to ${p.displayName} (${p.email})?',
      okLabel: 'Send',
    );
    if (!ok) return;
    _setBusy(p.id, true);
    try {
      await _api!.send(p.id);
      if (!mounted) return;
      setState(() {
        _items = _items.map((x) => x.id == p.id ? x.copyWith(sent: true, error: '') : x).toList();
      });
      _snack('Email sent to ${p.displayName}.');
      _loadStats();
      _loadQuota();
    } catch (e) {
      _snack(e.toString(), error: true);
    } finally {
      _setBusy(p.id, false);
    }
  }

  Future<void> _sendFollowup(Professor p) async {
    final ok = await _confirm(
      'Send follow-up?',
      'Send follow-up email to ${p.displayName} (${p.email})?',
      okLabel: 'Send follow-up',
    );
    if (!ok) return;
    _setBusy(p.id, true);
    try {
      await _api!.sendFollowup(p.id);
      if (!mounted) return;
      setState(() {
        _items = _items.map((x) => x.id == p.id ? x.copyWith(followupSent: true, error: '') : x).toList();
      });
      _snack('Follow-up sent to ${p.displayName}.');
      _loadStats();
    } catch (e) {
      _snack(e.toString(), error: true);
    } finally {
      _setBusy(p.id, false);
    }
  }

  Future<void> _markStatus(Professor p, String status) async {
    _setBusy(p.id, true);
    try {
      await _api!.updateStatus(p.id, status);
      if (!mounted) return;
      setState(() {
        _items = _items.map((x) {
          if (x.id != p.id) return x;
          if (status == 'accepted') return x.copyWith(accepted: true, rejected: false, error: '');
          if (status == 'rejected') return x.copyWith(rejected: true, accepted: false, error: '');
          return x.copyWith(rejected: false, accepted: false);
        }).toList();
      });
      _snack('Status updated.');
      _loadStats();
    } catch (e) {
      _snack(e.toString(), error: true);
    } finally {
      _setBusy(p.id, false);
    }
  }

  Future<void> _logout() async {
    final ok = await _confirm('Sign out?', 'You will need to sign in again to use the app.', okLabel: 'Sign out');
    if (!ok || _api == null) return;
    await _api!.logout();
    if (!mounted) return;
    Navigator.of(context).pushAndRemoveUntil(
      MaterialPageRoute(builder: (_) => LoginScreen(api: _api!)),
      (_) => false,
    );
  }

  void _handleAuthError(Object e) {
    if (e is AuthException && mounted && _api != null) {
      _api!.setToken(null);
      Navigator.of(context).pushAndRemoveUntil(
        MaterialPageRoute(builder: (_) => LoginScreen(api: _api!)),
        (_) => false,
      );
    }
  }

  Future<void> _openSettings() async {
    final ctrl = TextEditingController(text: _api?.baseUrl ?? '');
    final saved = await showDialog<bool>(
      context: context,
      builder: (ctx) => AlertDialog(
        title: const Text('Backend settings'),
        content: Column(
          mainAxisSize: MainAxisSize.min,
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            const Text(
              'API base URL (points to your hosted api.php).',
              style: TextStyle(fontSize: 13, color: AppColors.muted),
            ),
            const SizedBox(height: 10),
            TextField(
              controller: ctrl,
              decoration: const InputDecoration(
                labelText: 'API base URL',
                hintText: 'https://your-host/api.php',
              ),
              keyboardType: TextInputType.url,
              autocorrect: false,
            ),
            const SizedBox(height: 10),
            const Text(
              'Tip: Android emulator uses http://10.0.2.2:8000/api.php for a local PHP server.',
              style: TextStyle(fontSize: 12, color: AppColors.muted),
            ),
          ],
        ),
        actions: [
          TextButton(onPressed: () => Navigator.pop(ctx, false), child: const Text('Cancel')),
          ElevatedButton(onPressed: () => Navigator.pop(ctx, true), child: const Text('Save')),
        ],
      ),
    );
    if (saved == true && _api != null) {
      final url = ctrl.text.trim();
      if (url.isEmpty) return;
      await _api!.updateBaseUrl(url);
      _snack('Backend URL saved.');
      await _refreshAll(reset: true);
    }
  }

  void _applySearch() {
    final v = _searchCtrl.text.trim();
    if (v == _search) return;
    setState(() => _search = v);
    _loadList(reset: true);
  }

  @override
  Widget build(BuildContext context) {
    if (_booting) {
      return const Scaffold(body: Center(child: CircularProgressIndicator()));
    }
    if (_bootError != null) {
      return Scaffold(
        body: Center(
          child: Padding(
            padding: const EdgeInsets.all(24),
            child: Column(
              mainAxisSize: MainAxisSize.min,
              children: [
                const Icon(Icons.error_outline, color: AppColors.danger, size: 40),
                const SizedBox(height: 12),
                Text(_bootError!, textAlign: TextAlign.center),
                const SizedBox(height: 16),
                ElevatedButton(onPressed: () { setState(() { _booting = true; _bootError = null; }); _init(); }, child: const Text('Retry')),
              ],
            ),
          ),
        ),
      );
    }

    return Scaffold(
      appBar: AppBar(
        title: const Text('CSC Outreach'),
        actions: [
          IconButton(
            tooltip: 'Refresh',
            onPressed: () => _refreshAll(reset: true),
            icon: const Icon(Icons.refresh),
          ),
          IconButton(
            tooltip: 'Settings',
            onPressed: _openSettings,
            icon: const Icon(Icons.settings_outlined),
          ),
          IconButton(
            tooltip: 'Logout',
            onPressed: _logout,
            icon: const Icon(Icons.logout),
          ),
          const SizedBox(width: 4),
        ],
      ),
      body: RefreshIndicator(
        onRefresh: () => _refreshAll(reset: true),
        child: CustomScrollView(
          controller: _scrollCtrl,
          slivers: [
            SliverToBoxAdapter(child: _buildHeader()),
            SliverToBoxAdapter(child: _buildFilters()),
            if (_loading)
              const SliverToBoxAdapter(
                child: Padding(
                  padding: EdgeInsets.symmetric(vertical: 60),
                  child: Center(child: CircularProgressIndicator()),
                ),
              )
            else if (_listError != null && _items.isEmpty)
              SliverToBoxAdapter(child: _buildError())
            else if (_items.isEmpty)
              SliverToBoxAdapter(child: _buildEmpty())
            else
              SliverPadding(
                padding: const EdgeInsets.fromLTRB(16, 8, 16, 16),
                sliver: SliverList.separated(
                  itemCount: _items.length + 1,
                  separatorBuilder: (_, __) => const SizedBox(height: 12),
                  itemBuilder: (context, index) {
                    if (index == _items.length) return _buildFooter();
                    final p = _items[index];
                    return ProfessorCard(
                      professor: p,
                      busy: _busyIds.contains(p.id),
                      onPreview: () => _openPreview(p),
                      onSend: () => _send(p),
                      onPreviewFollowup: () => _openFollowupPreview(p),
                      onSendFollowup: () => _sendFollowup(p),
                      onMarkAccepted: () => _markStatus(p, 'accepted'),
                      onMarkRejected: () => _markStatus(p, 'rejected'),
                      onResetStatus: () => _markStatus(p, 'reset'),
                      onOpenProfile: p.profile.isEmpty
                          ? null
                          : () async {
                              final uri = Uri.tryParse(p.profile);
                              if (uri == null) {
                                _snack('Invalid profile URL', error: true);
                                return;
                              }
                              final ok = await launchUrl(uri, mode: LaunchMode.externalApplication);
                              if (!ok && mounted) _snack('Could not open profile link', error: true);
                            },
                    );
                  },
                ),
              ),
          ],
        ),
      ),
    );
  }

  Widget _buildHeader() {
    final stats = _stats;
    final quota = _quota;
    return Padding(
      padding: const EdgeInsets.fromLTRB(16, 16, 16, 8),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          const Text(
            'Professor outreach',
            style: TextStyle(fontSize: 14, color: AppColors.muted, fontWeight: FontWeight.w500),
          ),
          const SizedBox(height: 12),
          LayoutBuilder(builder: (context, c) {
            final wide = c.maxWidth > 700;
            final tiles = [
              StatTile(
                label: 'Professors',
                value: stats == null ? '—' : '${stats.total}',
                icon: Icons.people_alt_outlined,
                color: AppColors.primary,
                softColor: AppColors.primarySoft,
                subtitle: 'Total in database',
              ),
              StatTile(
                label: 'Universities',
                value: stats == null ? '—' : '${stats.universities}',
                icon: Icons.account_balance_outlined,
                color: AppColors.blue,
                softColor: AppColors.blueSoft,
                subtitle: 'Distinct institutions',
              ),
              StatTile(
                label: 'Sent today',
                value: quota == null ? '—' : '${quota.sentToday} / ${quota.limit}',
                icon: Icons.send_outlined,
                color: AppColors.warn,
                softColor: AppColors.warnSoft,
                subtitle: quota == null ? null : '${quota.remaining} remaining · ${quota.day}',
              ),
            ];
            if (wide) {
              return Row(
                children: [
                  Expanded(child: tiles[0]),
                  const SizedBox(width: 12),
                  Expanded(child: tiles[1]),
                  const SizedBox(width: 12),
                  Expanded(child: tiles[2]),
                ],
              );
            }
            return Column(
              children: [
                tiles[0],
                const SizedBox(height: 10),
                tiles[1],
                const SizedBox(height: 10),
                tiles[2],
              ],
            );
          }),
        ],
      ),
    );
  }

  Widget _buildFilters() {
    return Padding(
      padding: const EdgeInsets.fromLTRB(16, 8, 16, 8),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Row(
            children: [
              Expanded(
                child: TextField(
                  controller: _searchCtrl,
                  decoration: InputDecoration(
                    hintText: 'Search professor, university, email, research…',
                    prefixIcon: const Icon(Icons.search),
                    suffixIcon: _search.isNotEmpty
                        ? IconButton(
                            tooltip: 'Clear search',
                            icon: const Icon(Icons.close),
                            onPressed: () {
                              _searchCtrl.clear();
                              setState(() => _search = '');
                              _loadList(reset: true);
                            },
                          )
                        : null,
                  ),
                  textInputAction: TextInputAction.search,
                  onSubmitted: (_) => _applySearch(),
                ),
              ),
              const SizedBox(width: 10),
              SizedBox(
                height: 48,
                child: ElevatedButton(
                  onPressed: _applySearch,
                  child: const Text('Search'),
                ),
              ),
            ],
          ),
          const SizedBox(height: 12),
          SingleChildScrollView(
            scrollDirection: Axis.horizontal,
            child: Row(
              children: _filters.map((f) {
                final selected = _filter == f['key'];
                return Padding(
                  padding: const EdgeInsets.only(right: 8),
                  child: ChoiceChip(
                    label: Text(f['label']!),
                    selected: selected,
                    onSelected: (_) {
                      if (selected) return;
                      setState(() => _filter = f['key']!);
                      _loadList(reset: true);
                    },
                    selectedColor: AppColors.primarySoft,
                    labelStyle: TextStyle(
                      color: selected ? AppColors.primary : AppColors.text,
                      fontWeight: FontWeight.w600,
                    ),
                    side: BorderSide(color: selected ? AppColors.primary : AppColors.border),
                    backgroundColor: AppColors.surface,
                    showCheckmark: false,
                  ),
                );
              }).toList(),
            ),
          ),
          const SizedBox(height: 10),
          Row(
            children: [
              Expanded(
                child: DropdownButtonFormField<String>(
                  value: _uni,
                  isExpanded: true,
                  decoration: const InputDecoration(labelText: 'University'),
                  items: [
                    const DropdownMenuItem<String>(value: '', child: Text('All universities')),
                    ..._universities.map((u) => DropdownMenuItem<String>(
                          value: u,
                          child: Text(u, overflow: TextOverflow.ellipsis),
                        )),
                  ],
                  onChanged: (v) {
                    setState(() => _uni = v ?? '');
                    _loadList(reset: true);
                  },
                ),
              ),
              const SizedBox(width: 10),
              SizedBox(
                width: 180,
                child: DropdownButtonFormField<String>(
                  value: _sort,
                  isExpanded: true,
                  decoration: const InputDecoration(labelText: 'Sort'),
                  items: _sorts
                      .map((s) => DropdownMenuItem<String>(value: s['key'], child: Text(s['label']!)))
                      .toList(),
                  onChanged: (v) {
                    setState(() => _sort = v ?? '');
                    _loadList(reset: true);
                  },
                ),
              ),
            ],
          ),
          const SizedBox(height: 10),
          Row(
            children: [
              Text(
                _total > 0 ? '$_total result${_total == 1 ? '' : 's'}' : 'No results',
                style: const TextStyle(fontSize: 12, color: AppColors.muted, fontWeight: FontWeight.w600),
              ),
              const Spacer(),
              if (_listError != null && _items.isNotEmpty)
                Text('Refresh failed', style: TextStyle(fontSize: 12, color: AppColors.warn)),
            ],
          ),
        ],
      ),
    );
  }

  Widget _buildFooter() {
    if (_loadingMore) {
      return const Padding(
        padding: EdgeInsets.symmetric(vertical: 20),
        child: Center(child: CircularProgressIndicator()),
      );
    }
    if (_more) {
      return Padding(
        padding: const EdgeInsets.symmetric(vertical: 8),
        child: Center(
          child: OutlinedButton.icon(
            onPressed: () => _loadList(reset: false),
            icon: const Icon(Icons.expand_more),
            label: const Text('Load more'),
          ),
        ),
      );
    }
    return const Padding(
      padding: EdgeInsets.symmetric(vertical: 20),
      child: Center(
        child: Text('End of list', style: TextStyle(color: AppColors.muted, fontSize: 12)),
      ),
    );
  }

  Widget _buildEmpty() {
    return Padding(
      padding: const EdgeInsets.symmetric(vertical: 60, horizontal: 24),
      child: Column(
        children: [
          Container(
            width: 64,
            height: 64,
            decoration: BoxDecoration(color: AppColors.surfaceAlt, borderRadius: BorderRadius.circular(16)),
            child: const Icon(Icons.inbox_outlined, color: AppColors.muted, size: 30),
          ),
          const SizedBox(height: 14),
          const Text('No professors found', style: TextStyle(fontSize: 16, fontWeight: FontWeight.w700, color: AppColors.text)),
          const SizedBox(height: 6),
          const Text(
            'Try a different filter, university, or search term.',
            textAlign: TextAlign.center,
            style: TextStyle(fontSize: 13, color: AppColors.muted),
          ),
        ],
      ),
    );
  }

  Widget _buildError() {
    return Padding(
      padding: const EdgeInsets.symmetric(vertical: 60, horizontal: 24),
      child: Column(
        children: [
          const Icon(Icons.cloud_off_outlined, color: AppColors.danger, size: 40),
          const SizedBox(height: 12),
          const Text('Could not load data', style: TextStyle(fontSize: 16, fontWeight: FontWeight.w700, color: AppColors.text)),
          const SizedBox(height: 6),
          Text(
            _listError ?? 'Unknown error',
            textAlign: TextAlign.center,
            style: const TextStyle(fontSize: 13, color: AppColors.muted),
          ),
          const SizedBox(height: 14),
          ElevatedButton.icon(
            onPressed: () => _loadList(reset: true),
            icon: const Icon(Icons.refresh),
            label: const Text('Retry'),
          ),
          const SizedBox(height: 8),
          TextButton(onPressed: _openSettings, child: const Text('Check backend URL')),
        ],
      ),
    );
  }
}








