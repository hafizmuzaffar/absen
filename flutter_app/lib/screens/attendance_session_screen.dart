import 'package:flutter/material.dart';
import '../services/api_service.dart';
import 'login_screen.dart';

class AttendanceSessionScreen extends StatefulWidget {
  final Map<String, dynamic> classData;

  const AttendanceSessionScreen({super.key, required this.classData});

  @override
  State<AttendanceSessionScreen> createState() => _AttendanceSessionScreenState();
}

class _AttendanceSessionScreenState extends State<AttendanceSessionScreen> {
  final _codeController = TextEditingController();
  final List<dynamic> _attendance = [];
  String? _activeSessionId;
  String? _selectedSubjectId;
  bool _loading = false;
  String? _message;
  bool _isSuccess = false;

  List<Map<String, dynamic>> get _subjects {
    final raw = widget.classData['subjects'];
    if (raw is List) {
      return raw.whereType<Map<String, dynamic>>().toList();
    }
    return [];
  }

  @override
  void initState() {
    super.initState();
    if (_subjects.isNotEmpty) {
      _selectedSubjectId = _subjects.first['id']?.toString();
    } else if (widget.classData['subject_id'] != null) {
      _selectedSubjectId = widget.classData['subject_id']?.toString();
    }
  }

  @override
  void dispose() {
    _codeController.dispose();
    super.dispose();
  }

  Future<void> _loadSessionAttendance() async {
    final sessionId = _activeSessionId;
    if (sessionId == null || sessionId.isEmpty) return;

    try {
      final result = await ApiService.getSessionList(sessionId);
      if (!mounted) return;
      setState(() {
        _attendance
          ..clear()
          ..addAll((result['data'] as List<dynamic>?) ?? []);
      });
    } catch (_) {
      // Keep current list on transient refresh failure
    }
  }

  Future<void> _openSession() async {
    if (_selectedSubjectId == null || _selectedSubjectId!.isEmpty) {
      setState(() {
        _message = 'No subject configured for this class.';
        _isSuccess = false;
      });
      return;
    }

    setState(() => _loading = true);
    try {
      final result = await ApiService.openSession({
        'class_id': widget.classData['id'],
        'subject_id': _selectedSubjectId,
        'academic_year_id': widget.classData['academic_year_id'],
        'attendance_date': DateTime.now().toIso8601String().split('T').first,
        'open_time': '07:00',
        'close_time': '08:00',
        'late_threshold': '07:10',
      });
      if (!mounted) return;

      final sessionData = result['data'] as Map<String, dynamic>?;
      setState(() {
        _activeSessionId = sessionData?['id']?.toString();
        _message = result['message']?.toString() ?? 'Session opened';
        _isSuccess = _activeSessionId != null;
        _loading = false;
      });
      await _loadSessionAttendance();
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
        _message = 'Error: ${e.message}';
        _isSuccess = false;
        _loading = false;
      });
    } catch (e) {
      if (!mounted) return;
      setState(() {
        _message = 'Error: $e';
        _isSuccess = false;
        _loading = false;
      });
    }
  }

  Future<void> _scan() async {
    if (_activeSessionId == null || _activeSessionId!.isEmpty) {
      setState(() {
        _message = 'Open an attendance session first.';
        _isSuccess = false;
      });
      return;
    }

    final code = _codeController.text.trim();
    if (code.isEmpty) return;

    setState(() => _loading = true);
    try {
      final result = await ApiService.scanAttendance({
        'session_id': _activeSessionId,
        'code': code,
      });
      if (!mounted) return;

      setState(() {
        _message = result['message']?.toString() ?? 'Scanned';
        _isSuccess = result['data'] != null;
        _loading = false;
      });
      _codeController.clear();
      await _loadSessionAttendance();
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
        _message = 'Error: ${e.message}';
        _isSuccess = false;
        _loading = false;
      });
    } catch (e) {
      if (!mounted) return;
      setState(() {
        _message = 'Error: $e';
        _isSuccess = false;
        _loading = false;
      });
    }
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: AppBar(title: Text(widget.classData['name']?.toString() ?? 'Attendance')),
      body: Padding(
        padding: const EdgeInsets.all(16),
        child: Column(
          children: [
            if (_subjects.isNotEmpty)
              Padding(
                padding: const EdgeInsets.only(bottom: 12),
                child: DropdownButtonFormField<String>(
                  initialValue: _selectedSubjectId,
                  decoration: const InputDecoration(
                    labelText: 'Subject',
                    border: OutlineInputBorder(),
                  ),
                  items: _subjects
                      .map((s) => DropdownMenuItem<String>(
                            value: s['id']?.toString(),
                            child: Text(s['name']?.toString() ?? ''),
                          ))
                      .toList(),
                  onChanged: _activeSessionId != null
                      ? null
                      : (val) => setState(() => _selectedSubjectId = val),
                ),
              ),
            ElevatedButton.icon(
              onPressed: (_loading || _activeSessionId != null) ? null : _openSession,
              icon: const Icon(Icons.play_arrow),
              label: Text(_activeSessionId == null ? 'Open Attendance Session' : 'Session Active'),
            ),
            const SizedBox(height: 16),
            Row(
              children: [
                Expanded(
                  child: TextField(
                    controller: _codeController,
                    textInputAction: TextInputAction.done,
                    onSubmitted: (_) => _loading ? null : _scan(),
                    decoration: const InputDecoration(
                      labelText: 'Scan Code',
                      border: OutlineInputBorder(),
                    ),
                  ),
                ),
                const SizedBox(width: 8),
                ElevatedButton(
                  onPressed: _loading ? null : _scan,
                  child: const Text('Scan'),
                ),
              ],
            ),
            const SizedBox(height: 16),
            if (_message != null)
              Container(
                width: double.infinity,
                padding: const EdgeInsets.all(12),
                decoration: BoxDecoration(
                  color: _isSuccess
                      ? Colors.green.withValues(alpha: 0.1)
                      : Colors.red.withValues(alpha: 0.1),
                  borderRadius: BorderRadius.circular(8),
                ),
                child: Text(
                  _message!,
                  style: TextStyle(color: _isSuccess ? Colors.green : Colors.red),
                ),
              ),
            const SizedBox(height: 16),
            Expanded(
              child: _loading
                  ? const Center(child: CircularProgressIndicator())
                  : _attendance.isEmpty
                      ? const Center(child: Text('No attendance recorded yet.'))
                      : ListView.builder(
                          itemCount: _attendance.length,
                          itemBuilder: (_, i) {
                            final item = _attendance[i] as Map<String, dynamic>;
                            return ListTile(
                              leading: const Icon(Icons.person),
                              title: Text(item['student_name']?.toString() ?? ''),
                              subtitle: Text(item['status']?.toString() ?? ''),
                            );
                          },
                        ),
            ),
          ],
        ),
      ),
    );
  }
}
