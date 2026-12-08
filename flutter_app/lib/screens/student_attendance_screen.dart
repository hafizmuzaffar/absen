import 'package:flutter/material.dart';
import '../services/api_service.dart';
import 'login_screen.dart';

class StudentAttendanceScreen extends StatefulWidget {
  const StudentAttendanceScreen({super.key});

  @override
  State<StudentAttendanceScreen> createState() => _StudentAttendanceScreenState();
}

class _StudentAttendanceScreenState extends State<StudentAttendanceScreen> {
  List<dynamic> _attendances = [];
  bool _loading = true;
  String? _error;

  @override
  void initState() {
    super.initState();
    _loadAttendance();
  }

  Future<void> _loadAttendance() async {
    setState(() {
      _loading = true;
      _error = null;
    });

    try {
      final result = await ApiService.getStudentAttendance();
      if (!mounted) return;
      setState(() {
        _attendances = (result['data'] as List<dynamic>?) ?? [];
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
        _error = 'Gagal memuat riwayat: $e';
        _loading = false;
      });
    }
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: AppBar(title: const Text('Riwayat Absensi')),
      body: _loading
          ? const Center(child: CircularProgressIndicator())
          : _error != null
              ? Center(
                  child: Column(
                    mainAxisSize: MainAxisSize.min,
                    children: [
                      Text(_error!, style: const TextStyle(color: Colors.red)),
                      const SizedBox(height: 12),
                      ElevatedButton(onPressed: _loadAttendance, child: const Text('Coba Lagi')),
                    ],
                  ),
                )
              : RefreshIndicator(
                  onRefresh: _loadAttendance,
                  child: _attendances.isEmpty
                      ? ListView(
                          children: const [
                            SizedBox(height: 120),
                            Center(child: Text('Belum ada riwayat absensi.')),
                          ],
                        )
                      : ListView.builder(
                          itemCount: _attendances.length,
                          itemBuilder: (_, i) {
                            final item = _attendances[i] as Map<String, dynamic>;
                            final session = (item['session'] as Map<String, dynamic>?) ?? {};
                            final status = item['status']?.toString() ?? '';
                            final Color statusColor = switch (status) {
                              'PRESENT' => Colors.green,
                              'LATE' => Colors.orange,
                              'ABSENT' => Colors.red,
                              _ => Colors.grey,
                            };

                            return Card(
                              margin: const EdgeInsets.symmetric(horizontal: 16, vertical: 8),
                              child: ListTile(
                                leading: Icon(
                                  status == 'PRESENT'
                                      ? Icons.check_circle
                                      : status == 'LATE'
                                          ? Icons.access_time
                                          : Icons.cancel,
                                  color: statusColor,
                                ),
                                title: Text(session['attendance_date']?.toString() ?? '-'),
                                subtitle: Text('${session['subject_name'] ?? '-'} • ${item['source'] ?? '-'}'),
                                trailing: Text(
                                  status,
                                  style: TextStyle(color: statusColor, fontWeight: FontWeight.bold),
                                ),
                              ),
                            );
                          },
                        ),
                ),
    );
  }
}
