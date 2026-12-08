import 'package:flutter/material.dart';
import '../services/api_service.dart';
import 'login_screen.dart';

class AbsenceRequestsScreen extends StatefulWidget {
  const AbsenceRequestsScreen({super.key});

  @override
  State<AbsenceRequestsScreen> createState() => _AbsenceRequestsScreenState();
}

class _AbsenceRequestsScreenState extends State<AbsenceRequestsScreen> {
  List<dynamic> _requests = [];
  bool _loading = true;
  String? _submittingId;
  String? _error;

  @override
  void initState() {
    super.initState();
    _loadRequests();
  }

  Future<void> _loadRequests() async {
    setState(() {
      _loading = true;
      _error = null;
    });

    try {
      final result = await ApiService.getAbsenceRequests();
      if (!mounted) return;
      setState(() {
        _requests = (result['data'] as List<dynamic>?) ?? [];
        _loading = false;
      });
    } on ApiException catch (e) {
      if (!mounted) return;
      if (e.isUnauthorized) {
        Navigator.pushAndRemoveUntil(
          context,
          MaterialPageRoute(builder: (_) => const LoginScreen()),
          (_) => false,
        );
        return;
      }
      setState(() {
        _error = e.message;
        _loading = false;
      });
    } catch (e) {
      if (!mounted) return;
      setState(() {
        _error = 'Failed to load requests: $e';
        _loading = false;
      });
    }
  }

  Future<void> _approve(String id) async {
    setState(() => _submittingId = id);
    try {
      await ApiService.approveRequest(id);
      if (!mounted) return;
      ScaffoldMessenger.of(context).showSnackBar(
        const SnackBar(content: Text('Absence request approved')),
      );
      await _loadRequests();
    } on ApiException catch (e) {
      if (!mounted) return;
      if (e.isUnauthorized) {
        Navigator.pushAndRemoveUntil(
          context,
          MaterialPageRoute(builder: (_) => const LoginScreen()),
          (_) => false,
        );
        return;
      }
      ScaffoldMessenger.of(context).showSnackBar(
        SnackBar(content: Text('Failed to approve: ${e.message}')),
      );
    } catch (e) {
      if (!mounted) return;
      ScaffoldMessenger.of(context).showSnackBar(
        SnackBar(content: Text('Failed to approve: $e')),
      );
    } finally {
      if (mounted) {
        setState(() => _submittingId = null);
      }
    }
  }

  Future<void> _reject(String id) async {
    final controller = TextEditingController();
    String? reason;
    try {
      reason = await showDialog<String>(
        context: context,
        builder: (dialogContext) => AlertDialog(
          title: const Text('Reject Request'),
          content: TextField(
            controller: controller,
            decoration: const InputDecoration(labelText: 'Reason'),
          ),
          actions: [
            TextButton(
              onPressed: () => Navigator.pop(dialogContext),
              child: const Text('Cancel'),
            ),
            TextButton(
              onPressed: () => Navigator.pop(dialogContext, controller.text.trim()),
              child: const Text('Reject'),
            ),
          ],
        ),
      );
    } finally {
      controller.dispose();
    }

    if (!mounted || reason == null || reason.isEmpty) return;

    setState(() => _submittingId = id);
    try {
      await ApiService.rejectRequest(id, reason);
      if (!mounted) return;
      ScaffoldMessenger.of(context).showSnackBar(
        const SnackBar(content: Text('Absence request rejected')),
      );
      await _loadRequests();
    } on ApiException catch (e) {
      if (!mounted) return;
      if (e.isUnauthorized) {
        Navigator.pushAndRemoveUntil(
          context,
          MaterialPageRoute(builder: (_) => const LoginScreen()),
          (_) => false,
        );
        return;
      }
      ScaffoldMessenger.of(context).showSnackBar(
        SnackBar(content: Text('Failed to reject: ${e.message}')),
      );
    } catch (e) {
      if (!mounted) return;
      ScaffoldMessenger.of(context).showSnackBar(
        SnackBar(content: Text('Failed to reject: $e')),
      );
    } finally {
      if (mounted) {
        setState(() => _submittingId = null);
      }
    }
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: AppBar(title: const Text('Absence Requests')),
      body: _loading
          ? const Center(child: CircularProgressIndicator())
          : _error != null
              ? Center(
                  child: Column(
                    mainAxisSize: MainAxisSize.min,
                    children: [
                      Text(_error!, style: const TextStyle(color: Colors.red)),
                      const SizedBox(height: 12),
                      ElevatedButton(onPressed: _loadRequests, child: const Text('Retry')),
                    ],
                  ),
                )
              : RefreshIndicator(
                  onRefresh: _loadRequests,
                  child: _requests.isEmpty
                      ? ListView(
                          children: const [
                            SizedBox(height: 120),
                            Center(child: Text('No absence requests found.')),
                          ],
                        )
                      : ListView.builder(
                          itemCount: _requests.length,
                          itemBuilder: (_, i) {
                            final req = _requests[i] as Map<String, dynamic>;
                            final id = req['id']?.toString() ?? '';
                            final status = req['status']?.toString() ?? '-';
                            final isBusy = _submittingId == id;

                            return Card(
                              margin: const EdgeInsets.symmetric(horizontal: 16, vertical: 8),
                              child: Padding(
                                padding: const EdgeInsets.all(16),
                                child: Column(
                                  crossAxisAlignment: CrossAxisAlignment.start,
                                  children: [
                                    Row(
                                      mainAxisAlignment: MainAxisAlignment.spaceBetween,
                                      children: [
                                        Text(
                                          req['student_name']?.toString() ?? '-',
                                          style: const TextStyle(fontWeight: FontWeight.bold),
                                        ),
                                        Chip(label: Text(status)),
                                      ],
                                    ),
                                    const SizedBox(height: 4),
                                    Text('Type: ${req['type'] ?? '-'}'),
                                    Text('Date: ${req['absence_date'] ?? '-'}'),
                                    Text('Reason: ${req['reason'] ?? '-'}'),
                                    if (req['rejection_reason'] != null &&
                                        req['rejection_reason'].toString().isNotEmpty)
                                      Text(
                                        'Rejection: ${req['rejection_reason']}',
                                        style: const TextStyle(color: Colors.red),
                                      ),
                                    const SizedBox(height: 8),
                                    if (status == 'PENDING')
                                      Row(
                                        mainAxisAlignment: MainAxisAlignment.end,
                                        children: [
                                          TextButton(
                                            onPressed: isBusy ? null : () => _reject(id),
                                            child: const Text('Reject', style: TextStyle(color: Colors.red)),
                                          ),
                                          ElevatedButton(
                                            onPressed: isBusy ? null : () => _approve(id),
                                            child: const Text('Approve'),
                                          ),
                                        ],
                                      ),
                                  ],
                                ),
                              ),
                            );
                          },
                        ),
                ),
    );
  }
}
