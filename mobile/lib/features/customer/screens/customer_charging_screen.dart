import 'package:flutter/material.dart';
import 'package:mobile_scanner/mobile_scanner.dart';
import '../../../core/i18n/app_strings.dart';
import '../../../core/network/api_client.dart';
import '../../../core/theme/app_theme.dart';
import '../../../core/widgets/premium_widgets.dart';
import '../../auth/models/auth_user.dart';
import 'live_charging_screen.dart';

class CustomerChargingScreen extends StatefulWidget {
  final ApiClient apiClient;
  final AuthUser user;
  final VoidCallback? onOpenReceipts;

  const CustomerChargingScreen({
    super.key,
    required this.apiClient,
    required this.user,
    this.onOpenReceipts,
  });

  @override
  State<CustomerChargingScreen> createState() => _CustomerChargingScreenState();
}

class _CustomerChargingScreenState extends State<CustomerChargingScreen> {
  final _qrController = TextEditingController(text: 'SC-QR-SC-TZ-1001');
  final _kwhController = TextEditingController(text: '3.6');
  String _tier = 'standard_direct';
  String _provider = 'mpesa';
  String? _quotedAmount;
  String? _statusMessage;
  bool _loading = false;
  bool _loadingStations = false;
  List<Map<String, dynamic>> _nearbyStations = [];

  @override
  void dispose() {
    _qrController.dispose();
    _kwhController.dispose();
    super.dispose();
  }

  Future<void> _scanQr() async {
    final scanned = await Navigator.of(context).push<String>(
      MaterialPageRoute(builder: (_) => const _QrScannerPage()),
    );
    if (scanned != null && scanned.isNotEmpty && mounted) {
      setState(() {
        _qrController.text = scanned;
        _statusMessage = null;
      });
      try {
        final resolved = await widget.apiClient.post('/charging/qr/resolve', {'qr_code': scanned});
        final data = (resolved['data'] as Map<String, dynamic>?) ?? {};
        final canStart = data['can_start_charging'] == true;
        final reasons = (data['blocking_reasons'] as List<dynamic>? ?? []).map((e) => e.toString()).toList();
        if (!canStart && reasons.isNotEmpty && mounted) {
          setState(() => _statusMessage = 'Station check failed: ${reasons.first}');
          ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text(reasons.first)));
          return;
        }
      } catch (_) {
        // Fallback to manual/legacy QR payload if station registry check is unavailable
      }
      if (mounted) _openChargingSheet();
    }
  }

  Future<void> _loadNearbyStations() async {
    setState(() {
      _loadingStations = true;
      _statusMessage = null;
    });
    try {
      final res = await widget.apiClient.get(
        '/customer/stations/nearby?lat=-6.7924&lng=39.2083&radius_km=25',
      );
      setState(() {
        _nearbyStations = (res['data'] as List<dynamic>? ?? []).cast<Map<String, dynamic>>();
      });
    } catch (e) {
      setState(() => _statusMessage = e.toString());
    } finally {
      if (mounted) setState(() => _loadingStations = false);
    }
  }

  Future<void> _fetchQuote([StateSetter? sheetSetState]) async {
    setState(() {
      _loading = true;
      _statusMessage = null;
    });
    sheetSetState?.call(() {});
    try {
      final res = await widget.apiClient.post('/charging/quote', {
        'service_tier': _tier,
        'target_kwh': double.tryParse(_kwhController.text) ?? 3.6,
      });
      setState(() => _quotedAmount = res['quoted_amount_tzs'].toString());
    } catch (e) {
      setState(() => _statusMessage = e.toString());
    } finally {
      if (mounted) {
        setState(() => _loading = false);
        sheetSetState?.call(() {});
      }
    }
  }

  Future<void> _initiateCharging([StateSetter? sheetSetState]) async {
    setState(() {
      _loading = true;
      _statusMessage = null;
    });
    sheetSetState?.call(() {});
    try {
      final res = await widget.apiClient.post('/charging/initiate', {
        'qr_code_payload': _qrController.text.trim(),
        'service_tier': _tier,
        'target_kwh': double.tryParse(_kwhController.text) ?? 3.6,
        'provider': _provider,
        'phone_number': widget.user.phone,
        'idempotency_key': 'mob-${DateTime.now().millisecondsSinceEpoch}',
      });
      final sessionUuid = res['session_uuid']?.toString();
      final reference = res['reference']?.toString() ?? 'SESSION';
      final quotedTzs = res['quoted_amount_tzs']?.toString() ?? (_quotedAmount ?? '0.00');
      setState(() {
        _statusMessage =
            'Session $reference initiated. Confirm ${_provider.toUpperCase()} prompt on ${widget.user.phone}.';
      });
      if (mounted && sessionUuid != null && sessionUuid.isNotEmpty) {
        Navigator.of(context).pop(); // close bottom sheet
        Navigator.of(context).push(
          MaterialPageRoute(
            builder: (_) => LiveChargingScreen(
              apiClient: widget.apiClient,
              sessionUuid: sessionUuid,
              reference: reference,
              provider: _provider,
              phoneNumber: widget.user.phone,
              initialAmountTzs: quotedTzs,
              initialTargetKwh: _kwhController.text.trim(),
            ),
          ),
        );
      }
    } catch (e) {
      setState(() => _statusMessage = e.toString());
    } finally {
      if (mounted) {
        setState(() => _loading = false);
        sheetSetState?.call(() {});
      }
    }
  }

  void _openChargingSheet() {
    showModalBottomSheet<void>(
      context: context,
      isScrollControlled: true,
      backgroundColor: Colors.transparent,
      builder: (ctx) => StatefulBuilder(
        builder: (ctx, sheetSetState) {
          final rateLabel = _tier == 'premium_direct' ? '926' : '630';
          return Container(
            decoration: const BoxDecoration(
              color: Colors.white,
              borderRadius: BorderRadius.vertical(top: Radius.circular(28)),
            ),
            padding: EdgeInsets.fromLTRB(
              20,
              14,
              20,
              MediaQuery.of(ctx).viewInsets.bottom + 24,
            ),
            child: SingleChildScrollView(
              child: Column(
                mainAxisSize: MainAxisSize.min,
                crossAxisAlignment: CrossAxisAlignment.stretch,
                children: [
                  Center(
                    child: Container(
                      width: 40,
                      height: 4,
                      decoration: BoxDecoration(
                        color: AppTheme.borderSubtle,
                        borderRadius: BorderRadius.circular(2),
                      ),
                    ),
                  ),
                  const SizedBox(height: 16),
                  Row(
                    mainAxisAlignment: MainAxisAlignment.spaceBetween,
                    children: [
                      const Text(
                        'Configure Charging',
                        style: TextStyle(fontSize: 19, fontWeight: FontWeight.w800, color: AppTheme.textPrimary),
                      ),
                      StatusPill(status: _tier == 'premium_direct' ? 'premium' : 'standard'),
                    ],
                  ),
                  const SizedBox(height: 14),
                  // 3-column feature spec cards (inspired by modern EV detail sheet)
                  Row(
                    children: [
                      _specTile(Icons.bolt_rounded, 'Energy', '${_kwhController.text} kWh'),
                      const SizedBox(width: 8),
                      _specTile(Icons.speed_rounded, 'Rate', 'TZS $rateLabel'),
                      const SizedBox(width: 8),
                      _specTile(
                        Icons.payments_outlined,
                        'Quote',
                        _quotedAmount != null ? 'TZS $_quotedAmount' : 'Tap Quote',
                      ),
                    ],
                  ),
                  const SizedBox(height: 16),
                  TextField(
                    controller: _qrController,
                    decoration: InputDecoration(
                      labelText: 'Agent Box QR Code',
                      prefixIcon: const Icon(Icons.ev_station_rounded),
                      suffixIcon: IconButton(
                        icon: const Icon(Icons.qr_code_scanner),
                        onPressed: () {
                          Navigator.of(ctx).pop();
                          _scanQr();
                        },
                      ),
                    ),
                  ),
                  const SizedBox(height: 12),
                  TextField(
                    controller: _kwhController,
                    keyboardType: TextInputType.number,
                    onChanged: (_) => sheetSetState(() {}),
                    decoration: const InputDecoration(
                      labelText: 'Target Energy (kWh)',
                      prefixIcon: Icon(Icons.battery_charging_full_rounded),
                    ),
                  ),
                  const SizedBox(height: 14),
                  const Text(
                    'Mobile Money Provider',
                    style: TextStyle(fontSize: 12, fontWeight: FontWeight.w700, color: AppTheme.textMuted),
                  ),
                  const SizedBox(height: 8),
                  Row(
                    children: [
                      _providerChip('mpesa', 'M-Pesa', sheetSetState),
                      const SizedBox(width: 8),
                      _providerChip('mixx', 'Mixx', sheetSetState),
                      const SizedBox(width: 8),
                      _providerChip('airtel', 'Airtel', sheetSetState),
                    ],
                  ),
                  if (_statusMessage != null) ...[
                    const SizedBox(height: 12),
                    Container(
                      padding: const EdgeInsets.all(12),
                      decoration: BoxDecoration(
                        color: AppTheme.mintSoft,
                        borderRadius: BorderRadius.circular(12),
                        border: Border.all(color: AppTheme.mintBorder),
                      ),
                      child: Text(
                        _statusMessage!,
                        style: const TextStyle(fontSize: 12, color: AppTheme.forestDark, fontWeight: FontWeight.w600),
                      ),
                    ),
                  ],
                  const SizedBox(height: 18),
                  Row(
                    children: [
                      Expanded(
                        child: OutlinedButton(
                          onPressed: _loading ? null : () => _fetchQuote(sheetSetState),
                          child: const Text('Get Quote'),
                        ),
                      ),
                      const SizedBox(width: 12),
                      Expanded(
                        flex: 2,
                        child: ElevatedButton.icon(
                          onPressed: _loading ? null : () => _initiateCharging(sheetSetState),
                          icon: const Icon(Icons.bolt_rounded, color: AppTheme.smartGreen),
                          label: Text(_loading ? 'Processing...' : 'Pay & Charge'),
                        ),
                      ),
                    ],
                  ),
                ],
              ),
            ),
          );
        },
      ),
    );
  }

  Widget _specTile(IconData icon, String label, String value) {
    return Expanded(
      child: Container(
        padding: const EdgeInsets.symmetric(vertical: 12, horizontal: 10),
        decoration: BoxDecoration(
          color: AppTheme.surfaceLight,
          borderRadius: BorderRadius.circular(16),
          border: Border.all(color: AppTheme.borderSubtle),
        ),
        child: Column(
          children: [
            Icon(icon, size: 20, color: AppTheme.navy900),
            const SizedBox(height: 6),
            Text(label, style: const TextStyle(fontSize: 11, color: AppTheme.textMuted)),
            const SizedBox(height: 2),
            Text(
              value,
              maxLines: 1,
              overflow: TextOverflow.ellipsis,
              style: const TextStyle(fontSize: 12, fontWeight: FontWeight.w800, color: AppTheme.textPrimary),
            ),
          ],
        ),
      ),
    );
  }

  Widget _providerChip(String id, String label, StateSetter sheetSetState) {
    final selected = _provider == id;
    return Expanded(
      child: InkWell(
        borderRadius: BorderRadius.circular(14),
        onTap: () {
          setState(() => _provider = id);
          sheetSetState(() {});
        },
        child: Container(
          padding: const EdgeInsets.symmetric(vertical: 10),
          alignment: Alignment.center,
          decoration: BoxDecoration(
            color: selected ? AppTheme.navy900 : AppTheme.inputFill,
            borderRadius: BorderRadius.circular(14),
          ),
          child: Text(
            label,
            style: TextStyle(
              fontSize: 12,
              fontWeight: FontWeight.w700,
              color: selected ? AppTheme.smartGreen : AppTheme.textPrimary,
            ),
          ),
        ),
      ),
    );
  }

  @override
  Widget build(BuildContext context) {
    return ListView(
      padding: const EdgeInsets.fromLTRB(16, 6, 16, 20),
      children: [
        // Search / QR Pill Bar (Voltway style)
        Row(
          children: [
            Expanded(
              child: GestureDetector(
                onTap: _openChargingSheet,
                child: Container(
                  padding: const EdgeInsets.symmetric(horizontal: 16, vertical: 13),
                  decoration: BoxDecoration(
                    color: Colors.white,
                    borderRadius: BorderRadius.circular(28),
                    border: Border.all(color: AppTheme.borderSubtle),
                  ),
                  child: Row(
                    children: [
                      const Icon(Icons.search_rounded, color: AppTheme.textMuted, size: 20),
                      const SizedBox(width: 10),
                      Expanded(
                        child: Text(
                          _qrController.text.isNotEmpty
                              ? 'Station: ${_qrController.text}'
                              : 'Find charging stations near you',
                          overflow: TextOverflow.ellipsis,
                          style: const TextStyle(color: AppTheme.textMuted, fontSize: 13),
                        ),
                      ),
                    ],
                  ),
                ),
              ),
            ),
            const SizedBox(width: 10),
            Material(
              color: AppTheme.navy900,
              shape: const CircleBorder(),
              child: InkWell(
                customBorder: const CircleBorder(),
                onTap: _scanQr,
                child: const SizedBox(
                  width: 48,
                  height: 48,
                  child: Icon(Icons.qr_code_scanner_rounded, color: AppTheme.smartGreen, size: 22),
                ),
              ),
            ),
          ],
        ),
        const SizedBox(height: 16),

        // Hero Banner (Voltway Dark Navy + Electric Green)
        Container(
          padding: const EdgeInsets.all(20),
          decoration: BoxDecoration(
            gradient: const LinearGradient(
              colors: [AppTheme.navy900, AppTheme.forestDark],
              begin: Alignment.topLeft,
              end: Alignment.bottomRight,
            ),
            borderRadius: BorderRadius.circular(24),
            boxShadow: [
              BoxShadow(
                color: AppTheme.navy950.withValues(alpha: 0.16),
                blurRadius: 18,
                offset: const Offset(0, 8),
              ),
            ],
          ),
          child: Row(
            children: [
              Expanded(
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Text(
                      AppStrings.t('find_and_charge'),
                      style: const TextStyle(
                        color: Colors.white,
                        fontSize: 21,
                        fontWeight: FontWeight.w800,
                        letterSpacing: -0.4,
                      ),
                    ),
                    Text(
                      AppStrings.t('your_ev_today'),
                      style: const TextStyle(
                        color: AppTheme.smartGreen,
                        fontSize: 21,
                        fontWeight: FontWeight.w900,
                        letterSpacing: -0.4,
                      ),
                    ),
                    const SizedBox(height: 8),
                    Text(
                      AppStrings.t('hero_desc'),
                      style: const TextStyle(color: Colors.white70, fontSize: 12, height: 1.35),
                    ),
                    const SizedBox(height: 14),
                    ElevatedButton.icon(
                      onPressed: _scanQr,
                      style: ElevatedButton.styleFrom(
                        backgroundColor: AppTheme.smartGreen,
                        foregroundColor: AppTheme.navy950,
                        padding: const EdgeInsets.symmetric(horizontal: 16, vertical: 10),
                        textStyle: const TextStyle(fontWeight: FontWeight.w800, fontSize: 13),
                      ),
                      icon: const Icon(Icons.qr_code_scanner, size: 18),
                      label: Text(AppStrings.t('scan_and_charge')),
                    ),
                  ],
                ),
              ),
              const SizedBox(width: 12),
              Container(
                width: 78,
                height: 78,
                decoration: BoxDecoration(
                  color: Colors.white.withValues(alpha: 0.08),
                  borderRadius: BorderRadius.circular(22),
                  border: Border.all(color: AppTheme.smartGreen.withValues(alpha: 0.35)),
                ),
                child: const Icon(Icons.ev_station_rounded, color: AppTheme.smartGreen, size: 42),
              ),
            ],
          ),
        ),
        const SizedBox(height: 16),

        // Charger Tier Selector Pills (Voltway style)
        Row(
          children: [
            _tierCard(
              id: 'standard_direct',
              title: 'Standard Direct',
              subtitle: '630 TZS / kWh',
              icon: Icons.bolt_rounded,
            ),
            const SizedBox(width: 10),
            _tierCard(
              id: 'premium_direct',
              title: 'Premium Fast',
              subtitle: '926 TZS / kWh',
              icon: Icons.flash_on_rounded,
            ),
          ],
        ),
        const SizedBox(height: 20),

        // 2x2 Pastel Quick Action Grid (African Mobility Super-App style)
        const Text(
          'What do you need today?',
          style: TextStyle(fontSize: 16, fontWeight: FontWeight.w800, color: AppTheme.textPrimary),
        ),
        const SizedBox(height: 12),
        Row(
          children: [
            Expanded(
              child: _quickActionTile(
                title: 'Start Charge',
                subtitle: 'Quote & Pay',
                icon: Icons.electric_bolt_rounded,
                bg: AppTheme.pastelMint,
                accent: AppTheme.smartGreenDark,
                onTap: _openChargingSheet,
              ),
            ),
            const SizedBox(width: 12),
            Expanded(
              child: _quickActionTile(
                title: 'Nearby Boxes',
                subtitle: _loadingStations ? 'Searching...' : 'Find closest',
                icon: Icons.location_on_rounded,
                bg: AppTheme.pastelAmber,
                accent: const Color(0xFFD97706),
                onTap: _loadNearbyStations,
              ),
            ),
          ],
        ),
        const SizedBox(height: 12),
        Row(
          children: [
            Expanded(
              child: _quickActionTile(
                title: 'Scan QR Code',
                subtitle: 'Camera scanner',
                icon: Icons.qr_code_2_rounded,
                bg: AppTheme.pastelPurple,
                accent: const Color(0xFF7C3AED),
                onTap: _scanQr,
              ),
            ),
            const SizedBox(width: 12),
            Expanded(
              child: _quickActionTile(
                title: 'My Receipts',
                subtitle: 'History & kWh',
                icon: Icons.receipt_long_rounded,
                bg: AppTheme.pastelBlue,
                accent: const Color(0xFF2563EB),
                onTap: widget.onOpenReceipts ?? _openChargingSheet,
              ),
            ),
          ],
        ),

        if (_statusMessage != null) ...[
          const SizedBox(height: 14),
          Container(
            padding: const EdgeInsets.all(14),
            decoration: BoxDecoration(
              color: AppTheme.mintSoft,
              borderRadius: BorderRadius.circular(16),
              border: Border.all(color: AppTheme.mintBorder),
            ),
            child: Text(
              _statusMessage!,
              style: const TextStyle(fontSize: 12, fontWeight: FontWeight.w600, color: AppTheme.forestDark),
            ),
          ),
        ],

        // Nearby Stations Availability Section (Voltway style)
        const SizedBox(height: 22),
        Row(
          mainAxisAlignment: MainAxisAlignment.spaceBetween,
          children: [
            const Text(
              'Station Availability',
              style: TextStyle(fontSize: 16, fontWeight: FontWeight.w800, color: AppTheme.textPrimary),
            ),
            TextButton(
              onPressed: _loadingStations ? null : _loadNearbyStations,
              child: Text(
                _loadingStations ? 'Loading...' : 'Refresh',
                style: const TextStyle(color: AppTheme.smartGreenDark, fontWeight: FontWeight.w700),
              ),
            ),
          ],
        ),
        if (_nearbyStations.isEmpty)
          Container(
            padding: const EdgeInsets.all(18),
            decoration: BoxDecoration(
              color: Colors.white,
              borderRadius: BorderRadius.circular(20),
              border: Border.all(color: AppTheme.borderSubtle),
            ),
            child: Row(
              children: [
                Container(
                  width: 44,
                  height: 44,
                  decoration: BoxDecoration(
                    color: AppTheme.mintSoft,
                    borderRadius: BorderRadius.circular(14),
                  ),
                  child: const Icon(Icons.location_searching, color: AppTheme.smartGreenDark),
                ),
                const SizedBox(width: 12),
                const Expanded(
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      Text('Discover Nearby Agent Boxes', style: TextStyle(fontWeight: FontWeight.w700, fontSize: 13)),
                      SizedBox(height: 2),
                      Text(
                        'Tap "Nearby Boxes" above to see live online stations around you.',
                        style: TextStyle(color: AppTheme.textMuted, fontSize: 12),
                      ),
                    ],
                  ),
                ),
              ],
            ),
          )
        else
          ..._nearbyStations.map((s) {
            final online = s['online_status'] == 'online';
            return Container(
              margin: const EdgeInsets.only(bottom: 10),
              padding: const EdgeInsets.all(14),
              decoration: BoxDecoration(
                color: Colors.white,
                borderRadius: BorderRadius.circular(20),
                border: Border.all(color: AppTheme.borderSubtle),
              ),
              child: Row(
                children: [
                  Container(
                    width: 48,
                    height: 48,
                    decoration: BoxDecoration(
                      color: online ? AppTheme.mintSoft : AppTheme.inputFill,
                      borderRadius: BorderRadius.circular(14),
                    ),
                    child: Icon(
                      Icons.ev_station_rounded,
                      color: online ? AppTheme.smartGreenDark : AppTheme.textMuted,
                    ),
                  ),
                  const SizedBox(width: 12),
                  Expanded(
                    child: Column(
                      crossAxisAlignment: CrossAxisAlignment.start,
                      children: [
                        Text(
                          '${s['agent_name'] ?? s['serial_number']}',
                          style: const TextStyle(fontWeight: FontWeight.w700, fontSize: 14),
                        ),
                        const SizedBox(height: 2),
                        Text(
                          '${s['distance_km']} km · ${s['serial_number']}',
                          style: const TextStyle(color: AppTheme.textMuted, fontSize: 12),
                        ),
                        const SizedBox(height: 4),
                        StatusPill(status: '${s['online_status'] ?? 'offline'}'),
                      ],
                    ),
                  ),
                  ElevatedButton(
                    onPressed: () {
                      final qr = s['qr_code_payload'] as String?;
                      if (qr != null && qr.isNotEmpty) {
                        setState(() => _qrController.text = qr);
                        _openChargingSheet();
                      }
                    },
                    style: ElevatedButton.styleFrom(
                      backgroundColor: AppTheme.smartGreen,
                      foregroundColor: AppTheme.navy950,
                      padding: const EdgeInsets.symmetric(horizontal: 14, vertical: 10),
                      textStyle: const TextStyle(fontWeight: FontWeight.w800, fontSize: 12),
                    ),
                    child: const Text('Charge'),
                  ),
                ],
              ),
            );
          }),
      ],
    );
  }

  Widget _tierCard({
    required String id,
    required String title,
    required String subtitle,
    required IconData icon,
  }) {
    final active = _tier == id;
    return Expanded(
      child: InkWell(
        borderRadius: BorderRadius.circular(18),
        onTap: () => setState(() => _tier = id),
        child: AnimatedContainer(
          duration: const Duration(milliseconds: 160),
          padding: const EdgeInsets.all(14),
          decoration: BoxDecoration(
            color: active ? AppTheme.mintSoft : Colors.white,
            borderRadius: BorderRadius.circular(18),
            border: Border.all(
              color: active ? AppTheme.smartGreen : AppTheme.borderSubtle,
              width: active ? 1.6 : 1,
            ),
          ),
          child: Row(
            children: [
              Container(
                width: 36,
                height: 36,
                decoration: BoxDecoration(
                  color: active ? AppTheme.smartGreen : AppTheme.inputFill,
                  borderRadius: BorderRadius.circular(12),
                ),
                child: Icon(
                  icon,
                  size: 20,
                  color: active ? AppTheme.navy950 : AppTheme.textMuted,
                ),
              ),
              const SizedBox(width: 10),
              Expanded(
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Text(
                      title,
                      maxLines: 1,
                      overflow: TextOverflow.ellipsis,
                      style: const TextStyle(fontWeight: FontWeight.w700, fontSize: 12),
                    ),
                    Text(
                      subtitle,
                      style: TextStyle(
                        fontSize: 11,
                        fontWeight: FontWeight.w600,
                        color: active ? AppTheme.smartGreenDark : AppTheme.textMuted,
                      ),
                    ),
                  ],
                ),
              ),
            ],
          ),
        ),
      ),
    );
  }

  Widget _quickActionTile({
    required String title,
    required String subtitle,
    required IconData icon,
    required Color bg,
    required Color accent,
    required VoidCallback onTap,
  }) {
    return InkWell(
      borderRadius: BorderRadius.circular(20),
      onTap: onTap,
      child: Container(
        padding: const EdgeInsets.all(14),
        decoration: BoxDecoration(
          color: bg,
          borderRadius: BorderRadius.circular(20),
        ),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Container(
              width: 40,
              height: 40,
              decoration: BoxDecoration(
                color: Colors.white.withValues(alpha: 0.8),
                borderRadius: BorderRadius.circular(12),
              ),
              child: Icon(icon, color: accent, size: 22),
            ),
            const SizedBox(height: 12),
            Row(
              children: [
                Expanded(
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      Text(
                        title,
                        style: const TextStyle(fontWeight: FontWeight.w800, fontSize: 13, color: AppTheme.textPrimary),
                      ),
                      Text(
                        subtitle,
                        style: const TextStyle(fontSize: 11, color: AppTheme.textMuted),
                      ),
                    ],
                  ),
                ),
                Container(
                  width: 28,
                  height: 28,
                  decoration: BoxDecoration(color: accent, shape: BoxShape.circle),
                  child: const Icon(Icons.arrow_forward_rounded, color: Colors.white, size: 15),
                ),
              ],
            ),
          ],
        ),
      ),
    );
  }
}

class _QrScannerPage extends StatefulWidget {
  const _QrScannerPage();

  @override
  State<_QrScannerPage> createState() => _QrScannerPageState();
}

class _QrScannerPageState extends State<_QrScannerPage> {
  bool _popped = false;

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: AppBar(title: const Text('Scan Agent Box QR')),
      body: MobileScanner(
        onDetect: (capture) {
          if (_popped) return;
          for (final barcode in capture.barcodes) {
            final raw = barcode.rawValue;
            if (raw != null && raw.isNotEmpty) {
              _popped = true;
              Navigator.of(context).pop(raw);
              break;
            }
          }
        },
      ),
    );
  }
}
