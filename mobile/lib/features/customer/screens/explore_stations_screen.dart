import 'package:flutter/material.dart';
import '../../../core/network/api_client.dart';
import '../../../core/theme/app_theme.dart';
import '../../../core/widgets/premium_widgets.dart';
import '../../shared/screens/report_incident_screen.dart';

class ExploreStationsScreen extends StatefulWidget {
  final ApiClient apiClient;
  const ExploreStationsScreen({super.key, required this.apiClient});

  @override
  State<ExploreStationsScreen> createState() => _ExploreStationsScreenState();
}

class _ExploreStationsScreenState extends State<ExploreStationsScreen> {
  final _searchCtrl = TextEditingController();
  bool _loading = true;
  String? _error;
  List<Map<String, dynamic>> _stations = [];

  bool _availableOnly = false;
  bool _batterySwap = false;
  bool _dcOnly = false;
  bool _premiumOnly = false;

  @override
  void initState() {
    super.initState();
    _loadStations();
  }

  @override
  void dispose() {
    _searchCtrl.dispose();
    super.dispose();
  }

  Future<void> _loadStations() async {
    setState(() {
      _loading = true;
      _error = null;
    });

    final params = <String>[];
    if (_searchCtrl.text.trim().isNotEmpty) {
      params.add('q=${Uri.encodeQueryComponent(_searchCtrl.text.trim())}');
    }
    if (_availableOnly) params.add('available_only=1');
    if (_batterySwap) params.add('battery_swap=1');
    if (_dcOnly) params.add('dc_only=1');
    if (_premiumOnly) params.add('premium_charging=1');

    final query = params.isEmpty ? '' : '?${params.join('&')}';

    try {
      final res = await widget.apiClient.get('/stations$query');
      final list = (res['data'] as List?) ?? [];
      if (!mounted) return;
      setState(() {
        _stations = list.map((e) => Map<String, dynamic>.from(e as Map)).toList();
      });
    } catch (e) {
      if (mounted) setState(() => _error = e.toString());
    } finally {
      if (mounted) setState(() => _loading = false);
    }
  }

  Future<void> _openStationDetails(String stationUuid) async {
    try {
      final res = await widget.apiClient.get('/stations/$stationUuid');
      final detail = Map<String, dynamic>.from((res['data'] as Map?) ?? {});
      if (!mounted) return;

      final ports = ((detail['ports'] as List?) ?? [])
          .map((e) => Map<String, dynamic>.from(e as Map))
          .toList();
      final tariffs = ((detail['tariffs'] as List?) ?? [])
          .map((e) => Map<String, dynamic>.from(e as Map))
          .toList();

      showModalBottomSheet<void>(
        context: context,
        isScrollControlled: true,
        backgroundColor: Colors.transparent,
        builder: (ctx) => Container(
          constraints: BoxConstraints(maxHeight: MediaQuery.of(ctx).size.height * 0.85),
          decoration: const BoxDecoration(
            color: Colors.white,
            borderRadius: BorderRadius.vertical(top: Radius.circular(28)),
          ),
          padding: const EdgeInsets.all(20),
          child: SingleChildScrollView(
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              children: [
                Row(
                  children: [
                    Expanded(
                      child: Text(
                        '${detail['name'] ?? 'YaoYao Smart Charge Station'}',
                        style: const TextStyle(fontSize: 18, fontWeight: FontWeight.w800),
                      ),
                    ),
                    StatusPill(status: '${detail['operational_status'] ?? 'operational'}'),
                  ],
                ),
                const SizedBox(height: 6),
                Text(
                  '${detail['address'] ?? ''} · ${detail['region'] ?? ''}',
                  style: const TextStyle(color: Colors.black54, fontSize: 13),
                ),
                const SizedBox(height: 8),
                Text(
                  'Operator: ${detail['operator_name'] ?? 'YaoYao Smart Charge'} · Safety: ${detail['safety_status'] ?? 'safe'}',
                  style: const TextStyle(fontSize: 12, color: Colors.black87),
                ),
                const Divider(height: 24),
                const Text('Charging Ports', style: TextStyle(fontWeight: FontWeight.w700, fontSize: 14)),
                const SizedBox(height: 8),
                if (ports.isEmpty)
                  const Text('No ports registered for this station yet.', style: TextStyle(color: Colors.black54, fontSize: 12))
                else
                  ...ports.map((p) => Container(
                        margin: const EdgeInsets.only(bottom: 8),
                        padding: const EdgeInsets.all(12),
                        decoration: BoxDecoration(
                          color: Colors.grey.shade50,
                          borderRadius: BorderRadius.circular(14),
                          border: Border.all(color: Colors.grey.shade200),
                        ),
                        child: Row(
                          mainAxisAlignment: MainAxisAlignment.spaceBetween,
                          children: [
                            Column(
                              crossAxisAlignment: CrossAxisAlignment.start,
                              children: [
                                Text('${p['label'] ?? p['port_code']}', style: const TextStyle(fontWeight: FontWeight.w700)),
                                Text(
                                  '${p['connector_type']} · ${p['charging_level']} · ${p['rated_power_kw']} kW',
                                  style: const TextStyle(fontSize: 11, color: Colors.black54),
                                ),
                              ],
                            ),
                            StatusPill(status: p['reliably_available'] == true ? 'available' : '${p['status']}'),
                          ],
                        ),
                      )),
                const SizedBox(height: 12),
                const Text('Applicable Tariffs', style: TextStyle(fontWeight: FontWeight.w700, fontSize: 14)),
                const SizedBox(height: 6),
                ...tariffs.map((t) => Text(
                      '${t['name']}: TZS ${t['rate_tzs_per_kwh']}/kWh',
                      style: const TextStyle(fontSize: 12, color: Colors.black87),
                    )),
                const SizedBox(height: 16),
                OutlinedButton.icon(
                  onPressed: () {
                    Navigator.of(ctx).pop();
                    Navigator.of(context).push(
                      MaterialPageRoute(
                        builder: (_) => ReportIncidentScreen(
                          apiClient: widget.apiClient,
                          stationUuid: stationUuid,
                          stationName: '${detail['name'] ?? ''}',
                        ),
                      ),
                    );
                  },
                  icon: const Icon(Icons.report_problem_outlined),
                  label: const Text('Report Station or Safety Issue'),
                ),
              ],
            ),
          ),
        ),
      );
    } catch (e) {
      if (mounted) {
        ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text(e.toString())));
      }
    }
  }

  @override
  Widget build(BuildContext context) {
    return RefreshIndicator(
      onRefresh: _loadStations,
      child: ListView(
        padding: const EdgeInsets.all(16),
        children: [
          TextField(
            controller: _searchCtrl,
            decoration: InputDecoration(
              hintText: 'Search stations by name, city, or region...',
              prefixIcon: const Icon(Icons.search_rounded),
              suffixIcon: IconButton(
                icon: const Icon(Icons.arrow_forward_rounded),
                onPressed: _loadStations,
              ),
              filled: true,
              fillColor: Colors.white,
              border: OutlineInputBorder(borderRadius: BorderRadius.circular(16)),
            ),
            onSubmitted: (_) => _loadStations(),
          ),
          const SizedBox(height: 12),
          SingleChildScrollView(
            scrollDirection: Axis.horizontal,
            child: Row(
              children: [
                FilterChip(
                  label: const Text('Available'),
                  selected: _availableOnly,
                  onSelected: (v) {
                    setState(() => _availableOnly = v);
                    _loadStations();
                  },
                ),
                const SizedBox(width: 8),
                FilterChip(
                  label: const Text('Battery Swap'),
                  selected: _batterySwap,
                  onSelected: (v) {
                    setState(() => _batterySwap = v);
                    _loadStations();
                  },
                ),
                const SizedBox(width: 8),
                FilterChip(
                  label: const Text('DC Fast'),
                  selected: _dcOnly,
                  onSelected: (v) {
                    setState(() => _dcOnly = v);
                    _loadStations();
                  },
                ),
                const SizedBox(width: 8),
                FilterChip(
                  label: const Text('Premium'),
                  selected: _premiumOnly,
                  onSelected: (v) {
                    setState(() => _premiumOnly = v);
                    _loadStations();
                  },
                ),
              ],
            ),
          ),
          const SizedBox(height: 16),
          if (_loading)
            const Center(child: Padding(padding: EdgeInsets.all(24), child: CircularProgressIndicator()))
          else if (_error != null)
            Text(_error!, style: const TextStyle(color: Colors.red))
          else if (_stations.isEmpty)
            const Card(
              child: Padding(
                padding: EdgeInsets.all(24),
                child: Text('No charging stations match your current filters.', textAlign: TextAlign.center),
              ),
            )
          else
            ..._stations.map((s) {
              final avail = (s['availability'] as Map?) ?? {};
              final availPorts = avail['available_ports'] ?? 0;
              final totalPorts = avail['total_ports'] ?? 0;
              return Card(
                margin: const EdgeInsets.only(bottom: 12),
                shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(18)),
                child: ListTile(
                  contentPadding: const EdgeInsets.all(14),
                  leading: CircleAvatar(
                    backgroundColor: (availPorts as num) > 0
                        ? AppTheme.smartGreen.withValues(alpha: 0.2)
                        : Colors.grey.shade200,
                    child: Icon(
                      Icons.ev_station_rounded,
                      color: availPorts > 0 ? AppTheme.navy950 : Colors.grey,
                    ),
                  ),
                  title: Text('${s['name']}', style: const TextStyle(fontWeight: FontWeight.w800)),
                  subtitle: Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      const SizedBox(height: 4),
                      Text('${s['address'] ?? ''} · ${s['region'] ?? ''}', style: const TextStyle(fontSize: 12)),
                      const SizedBox(height: 4),
                      Text(
                        '$availPorts/$totalPorts ports available · ${s['operator_name'] ?? ''}',
                        style: const TextStyle(fontSize: 12, fontWeight: FontWeight.w600),
                      ),
                    ],
                  ),
                  trailing: StatusPill(status: '${avail['indicator'] ?? 'unavailable'}'),
                  onTap: () => _openStationDetails('${s['uuid']}'),
                ),
              );
            }),
        ],
      ),
    );
  }
}
