import 'package:flutter/material.dart';
import '../services/api_service.dart';
import 'absence_requests_screen.dart';
import 'classes_screen.dart';
import 'login_screen.dart';
import 'student_attendance_screen.dart';
import 'student_scan_screen.dart';

class DashboardScreen extends StatefulWidget {
  const DashboardScreen({super.key});

  @override
  State<DashboardScreen> createState() => _DashboardScreenState();
}

class _DashboardScreenState extends State<DashboardScreen> {
  Map<String, dynamic>? _stats;
  Map<String, dynamic>? _user;
  bool _loading = true;
  String? _error;

  @override
  void initState() {
    super.initState();
    _loadData();
  }

  Future<void> _loadData() async {
    setState(() {
      _loading = true;
      _error = null;
    });

    try {
      final results = await Future.wait([
        ApiService.getDashboard(),
        ApiService.me(),
      ]);
      if (!mounted) return;

      setState(() {
        _stats = (results[0]['data'] as Map<String, dynamic>?) ?? {};
        _user = (results[1]['data'] as Map<String, dynamic>?) ?? {};
        _loading = false;
      });
    } on ApiException catch (e) {
      if (!mounted) return;
      if (e.isUnauthorized) {
        Navigator.pushReplacement(
          context,
          MaterialPageRoute(builder: (_) => const LoginScreen()),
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
        _error = 'Failed to load dashboard: $e';
        _loading = false;
      });
    }
  }

  Future<void> _logout() async {
    await ApiService.logout();
    if (!mounted) return;
    Navigator.pushReplacement(
      context,
      MaterialPageRoute(builder: (_) => const LoginScreen()),
    );
  }

  @override
  Widget build(BuildContext context) {
    final role = _user?['role']?.toString() ?? '';
    final isStudent = role == 'STUDENT';
    final isParent = role == 'PARENT';

    return Scaffold(
      appBar: AppBar(
        title: const Text('Dashboard'),
        actions: [
          IconButton(icon: const Icon(Icons.logout), onPressed: _logout),
        ],
      ),
      body: _loading
          ? const Center(child: CircularProgressIndicator())
          : _error != null
              ? Center(
                  child: Padding(
                    padding: const EdgeInsets.all(24),
                    child: Column(
                      mainAxisSize: MainAxisSize.min,
                      children: [
                        Text(_error!, textAlign: TextAlign.center, style: const TextStyle(color: Colors.red)),
                        const SizedBox(height: 16),
                        ElevatedButton(onPressed: _loadData, child: const Text('Retry')),
                      ],
                    ),
                  ),
                )
              : RefreshIndicator(
                  onRefresh: _loadData,
                  child: ListView(
                    padding: const EdgeInsets.all(16),
                    children: [
                      Card(
                        child: ListTile(
                          leading: const Icon(Icons.person, size: 40),
                          title: Text(_user?['name']?.toString() ?? 'User'),
                          subtitle: Text(_user?['email']?.toString() ?? ''),
                        ),
                      ),
                      const SizedBox(height: 16),
                      Text(
                        isStudent
                            ? 'Ringkasan Kehadiran'
                            : isParent
                                ? 'Ringkasan Kehadiran Anak'
                                : "Today's Attendance",
                        style: const TextStyle(fontSize: 18, fontWeight: FontWeight.bold),
                      ),
                      const SizedBox(height: 8),
                      _buildStatGrid(isStudent, isParent),
                      const SizedBox(height: 24),
                      _buildMenuCard(isStudent, isParent),
                    ],
                  ),
                ),
    );
  }

  Widget _buildStatGrid(bool isStudent, bool isParent) {
    final data = _stats ?? {};

    if (isStudent || isParent) {
      final items = [
        {'label': 'Hadir', 'value': data['total_present'] ?? 0, 'color': Colors.green},
        {'label': 'Terlambat', 'value': data['total_late'] ?? 0, 'color': Colors.orange},
        {'label': 'Alpha', 'value': data['total_absent'] ?? 0, 'color': Colors.red},
        {'label': 'Izin', 'value': data['total_excused'] ?? 0, 'color': Colors.purple},
        {'label': 'Sakit', 'value': data['total_sick'] ?? 0, 'color': Colors.teal},
        {'label': 'Dispensasi', 'value': data['total_dispensation'] ?? 0, 'color': Colors.blue},
      ];

      return Column(
        children: [
          if (isStudent) ...[
            Text('${data['student_name'] ?? ''}', style: const TextStyle(fontSize: 18, fontWeight: FontWeight.bold)),
            Text('${data['student_code'] ?? ''}', style: const TextStyle(color: Colors.grey)),
          ] else
            Text(
              'Anak Terdaftar: ${data['total_children'] ?? 0}',
              style: const TextStyle(fontSize: 16, fontWeight: FontWeight.bold),
            ),
          const SizedBox(height: 16),
          _buildCardsGrid(items),
        ],
      );
    }

    final items = [
      {'label': 'Total Students', 'value': data['total_students'] ?? 0, 'color': Colors.blue},
      {'label': 'Present', 'value': data['present'] ?? 0, 'color': Colors.green},
      {'label': 'Late', 'value': data['late'] ?? 0, 'color': Colors.orange},
      {'label': 'Absent', 'value': data['absent'] ?? 0, 'color': Colors.red},
      {'label': 'Excused', 'value': data['excused'] ?? 0, 'color': Colors.purple},
      {'label': 'Sick', 'value': data['sick'] ?? 0, 'color': Colors.teal},
    ];

    return _buildCardsGrid(items);
  }

  Widget _buildCardsGrid(List<Map<String, dynamic>> items) {
    return GridView.builder(
      shrinkWrap: true,
      physics: const NeverScrollableScrollPhysics(),
      gridDelegate: const SliverGridDelegateWithFixedCrossAxisCount(
        crossAxisCount: 2,
        childAspectRatio: 1.5,
        crossAxisSpacing: 8,
        mainAxisSpacing: 8,
      ),
      itemCount: items.length,
      itemBuilder: (_, i) {
        final item = items[i];
        final color = item['color'] as Color;
        return Card(
          color: color.withValues(alpha: 0.1),
          child: Center(
            child: Column(
              mainAxisAlignment: MainAxisAlignment.center,
              children: [
                Text(
                  '${item['value']}',
                  style: TextStyle(fontSize: 28, fontWeight: FontWeight.bold, color: color),
                ),
                Text(item['label'] as String, style: const TextStyle(fontSize: 12)),
              ],
            ),
          ),
        );
      },
    );
  }

  Widget _buildMenuCard(bool isStudent, bool isParent) {
    if (isParent) {
      return const Card(
        child: ListTile(
          leading: Icon(Icons.info_outline),
          title: Text('Mode Wali Murid'),
          subtitle: Text('Tarik ke bawah untuk menyegarkan ringkasan kehadiran anak.'),
        ),
      );
    }

    if (isStudent) {
      return Column(
        children: [
          ListTile(
            leading: const Icon(Icons.qr_code),
            title: const Text('Scan QR Absensi'),
            trailing: const Icon(Icons.chevron_right),
            onTap: () => Navigator.push(context, MaterialPageRoute(builder: (_) => const StudentScanScreen())),
          ),
          ListTile(
            leading: const Icon(Icons.history),
            title: const Text('Riwayat Absensi'),
            trailing: const Icon(Icons.chevron_right),
            onTap: () => Navigator.push(context, MaterialPageRoute(builder: (_) => const StudentAttendanceScreen())),
          ),
        ],
      );
    }

    return Column(
      children: [
        ListTile(
          leading: const Icon(Icons.class_),
          title: const Text('My Classes'),
          trailing: const Icon(Icons.chevron_right),
          onTap: () => Navigator.push(context, MaterialPageRoute(builder: (_) => const ClassesScreen())),
        ),
        ListTile(
          leading: const Icon(Icons.assignment),
          title: const Text('Absence Requests'),
          trailing: const Icon(Icons.chevron_right),
          onTap: () => Navigator.push(context, MaterialPageRoute(builder: (_) => const AbsenceRequestsScreen())),
        ),
      ],
    );
  }
}
