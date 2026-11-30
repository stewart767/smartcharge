import 'package:flutter/material.dart';
import '../../../core/network/api_client.dart';
import '../../../core/theme/app_theme.dart';

class NotificationsScreen extends StatefulWidget {
  final ApiClient apiClient;
  final String rolePrefix; // 'customer' or 'agent'

  const NotificationsScreen({
    super.key,
    required this.apiClient,
    required this.rolePrefix,
  });

  @override
  State<NotificationsScreen> createState() => _NotificationsScreenState();
}

class _NotificationsScreenState extends State<NotificationsScreen> {
  List<Map<String, dynamic>> _items = [];
  int _unreadCount = 0;
  bool _loading = true;
  String? _error;

  @override
  void initState() {
    super.initState();
    _load();
  }

  Future<void> _load() async {
    setState(() {
      _loading = true;
      _error = null;
    });
    try {
      final res = await widget.apiClient.get('/${widget.rolePrefix}/notifications');
      final list = (res['data'] as List<dynamic>? ?? [])
          .cast<Map<String, dynamic>>();
      setState(() {
        _items = list;
        _unreadCount = (res['unread_count'] as num?)?.toInt() ?? 0;
      });
    } catch (e) {
      setState(() => _error = e.toString());
    } finally {
      if (mounted) setState(() => _loading = false);
    }
  }

  Future<void> _markRead(int id) async {
    try {
      await widget.apiClient.post('/${widget.rolePrefix}/notifications/$id/read', {});
      await _load();
    } catch (e) {
      if (mounted) {
        ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text(e.toString())));
      }
    }
  }

  Future<void> _markAllRead() async {
    try {
      await widget.apiClient.post('/${widget.rolePrefix}/notifications/read-all', {});
      await _load();
    } catch (e) {
      if (mounted) {
        ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text(e.toString())));
      }
    }
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: AppBar(
        title: Text('Notifications${_unreadCount > 0 ? ' ($_unreadCount)' : ''}'),
        actions: [
          if (_unreadCount > 0)
            TextButton(
              onPressed: _markAllRead,
              child: const Text('Mark all read', style: TextStyle(color: AppTheme.smartGreen)),
            ),
        ],
      ),
      body: _loading
          ? const Center(child: CircularProgressIndicator())
          : _error != null
              ? Center(child: Padding(padding: const EdgeInsets.all(24), child: Text(_error!)))
              : RefreshIndicator(
                  onRefresh: _load,
                  child: _items.isEmpty
                      ? ListView(
                          children: const [
                            SizedBox(height: 120),
                            Center(
                              child: Text('No notifications yet.', style: TextStyle(color: Colors.black54)),
                            ),
                          ],
                        )
                      : ListView.separated(
                          padding: const EdgeInsets.all(12),
                          itemCount: _items.length,
                          separatorBuilder: (_, __) => const SizedBox(height: 8),
                          itemBuilder: (context, index) {
                            final item = _items[index];
                            final isUnread = item['read_at'] == null;
                            return Card(
                              color: isUnread ? AppTheme.smartGreen.withValues(alpha: 0.06) : Colors.white,
                              child: ListTile(
                                leading: Icon(
                                  isUnread ? Icons.notifications_active : Icons.notifications_none,
                                  color: isUnread ? AppTheme.smartGreenDark : Colors.black45,
                                ),
                                title: Text(
                                  (item['title'] as String?) ?? 'Notification',
                                  style: TextStyle(
                                    fontWeight: isUnread ? FontWeight.bold : FontWeight.normal,
                                  ),
                                ),
                                subtitle: Column(
                                  crossAxisAlignment: CrossAxisAlignment.start,
                                  children: [
                                    const SizedBox(height: 4),
                                    Text((item['body'] as String?) ?? ''),
                                    if (item['created_at'] != null) ...[
                                      const SizedBox(height: 4),
                                      Text(
                                        item['created_at'].toString(),
                                        style: const TextStyle(fontSize: 11, color: Colors.black45),
                                      ),
                                    ],
                                  ],
                                ),
                                onTap: isUnread && item['id'] is int
                                    ? () => _markRead(item['id'] as int)
                                    : null,
                              ),
                            );
                          },
                        ),
                ),
    );
  }
}
