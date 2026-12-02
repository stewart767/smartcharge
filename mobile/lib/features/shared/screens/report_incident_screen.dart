import 'package:flutter/material.dart';
import '../../../core/network/api_client.dart';
import '../../../core/theme/app_theme.dart';

class ReportIncidentScreen extends StatefulWidget {
  final ApiClient apiClient;
  final String? stationUuid;
  final String? stationName;
  final String? chargingSessionUuid;

  const ReportIncidentScreen({
    super.key,
    required this.apiClient,
    this.stationUuid,
    this.stationName,
    this.chargingSessionUuid,
  });

  @override
  State<ReportIncidentScreen> createState() => _ReportIncidentScreenState();
}

class _ReportIncidentScreenState extends State<ReportIncidentScreen> {
  String _category = 'charger_not_working';
  String _priority = 'medium';
  final _descCtrl = TextEditingController();
  bool _submitting = false;
  String? _error;

  static const _categories = {
    'charger_not_working': 'Charger Not Working',
    'station_inaccessible': 'Station Inaccessible',
    'payment_problem': 'Payment Problem',
    'charging_interrupted': 'Charging Interrupted',
    'incorrect_billing': 'Incorrect Billing',
    'battery_problem': 'Battery Problem',
    'safety_concern': 'Safety Concern (Urgent)',
    'other': 'Other Complaint',
  };

  @override
  void dispose() {
    _descCtrl.dispose();
    super.dispose();
  }

  Future<void> _submit() async {
    if (_descCtrl.text.trim().length < 5) {
      setState(() => _error = 'Please describe the issue (at least 5 characters).');
      return;
    }

    setState(() {
      _submitting = true;
      _error = null;
    });

    try {
      final res = await widget.apiClient.post('/incidents', {
        'category': _category,
        'priority': _category == 'safety_concern' ? 'critical' : _priority,
        'description': _descCtrl.text.trim(),
        if (widget.stationUuid != null) 'station_uuid': widget.stationUuid,
        if (widget.chargingSessionUuid != null) 'charging_session_uuid': widget.chargingSessionUuid,
      });

      if (!mounted) return;
      ScaffoldMessenger.of(context).showSnackBar(
        SnackBar(content: Text('Incident reported: ${res['reference'] ?? 'Submitted'}')),
      );
      Navigator.of(context).pop(true);
    } catch (e) {
      if (mounted) setState(() => _error = e.toString());
    } finally {
      if (mounted) setState(() => _submitting = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: AppBar(title: const Text('Report Issue / Safety Incident')),
      body: ListView(
        padding: const EdgeInsets.all(20),
        children: [
          if (widget.stationName != null && widget.stationName!.isNotEmpty)
            Padding(
              padding: const EdgeInsets.only(bottom: 12),
              child: Text(
                'Station: ${widget.stationName}',
                style: const TextStyle(fontWeight: FontWeight.w700),
              ),
            ),
          DropdownButtonFormField<String>(
            initialValue: _category,
            decoration: const InputDecoration(labelText: 'Incident Category', border: OutlineInputBorder()),
            items: _categories.entries
                .map((e) => DropdownMenuItem(value: e.key, child: Text(e.value)))
                .toList(),
            onChanged: (v) {
              if (v != null) setState(() => _category = v);
            },
          ),
          const SizedBox(height: 16),
          DropdownButtonFormField<String>(
            initialValue: _priority,
            decoration: const InputDecoration(labelText: 'Priority', border: OutlineInputBorder()),
            items: const [
              DropdownMenuItem(value: 'low', child: Text('Low')),
              DropdownMenuItem(value: 'medium', child: Text('Medium')),
              DropdownMenuItem(value: 'high', child: Text('High')),
              DropdownMenuItem(value: 'critical', child: Text('Critical')),
            ],
            onChanged: (v) {
              if (v != null) setState(() => _priority = v);
            },
          ),
          const SizedBox(height: 16),
          TextField(
            controller: _descCtrl,
            maxLines: 5,
            decoration: const InputDecoration(
              labelText: 'Describe what happened',
              border: OutlineInputBorder(),
            ),
          ),
          if (_error != null) ...[
            const SizedBox(height: 12),
            Text(_error!, style: const TextStyle(color: Colors.red)),
          ],
          const SizedBox(height: 20),
          ElevatedButton.icon(
            onPressed: _submitting ? null : _submit,
            style: ElevatedButton.styleFrom(
              backgroundColor: AppTheme.navy950,
              foregroundColor: Colors.white,
              padding: const EdgeInsets.symmetric(vertical: 14),
            ),
            icon: const Icon(Icons.send_rounded),
            label: Text(_submitting ? 'Submitting...' : 'Submit Incident Report'),
          ),
        ],
      ),
    );
  }
}
