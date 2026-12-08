import 'package:flutter/material.dart';
import '../services/api_service.dart';
import 'login_screen.dart';

class StudentScanScreen extends StatefulWidget {
  const StudentScanScreen({super.key});

  @override
  State<StudentScanScreen> createState() => _StudentScanScreenState();
}

class _StudentScanScreenState extends State<StudentScanScreen> {
  final _sessionController = TextEditingController();
  final _codeController = TextEditingController();
  bool _loading = false;
  String? _message;
  bool _isSuccess = false;

  @override
  void dispose() {
    _sessionController.dispose();
    _codeController.dispose();
    super.dispose();
  }

  Future<void> _scan() async {
    final sessionId = _sessionController.text.trim();
    final code = _codeController.text.trim();
    if (sessionId.isEmpty || code.isEmpty) {
      setState(() {
        _message = 'Session ID dan QR Code wajib diisi.';
        _isSuccess = false;
      });
      return;
    }

    setState(() => _loading = true);
    try {
      final result = await ApiService.studentScan({
        'session_id': sessionId,
        'code': code,
      });
      if (!mounted) return;

      setState(() {
        _message = result['message']?.toString() ?? 'Scanned';
        _isSuccess = result['data'] != null;
        _loading = false;
      });
      if (_isSuccess) _codeController.clear();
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
      appBar: AppBar(title: const Text('Scan QR Absensi')),
      body: Padding(
        padding: const EdgeInsets.all(16),
        child: Column(
          children: [
            TextField(
              controller: _sessionController,
              textInputAction: TextInputAction.next,
              decoration: const InputDecoration(
                labelText: 'Session ID',
                border: OutlineInputBorder(),
              ),
            ),
            const SizedBox(height: 16),
            TextField(
              controller: _codeController,
              textInputAction: TextInputAction.done,
              onSubmitted: (_) => _loading ? null : _scan(),
              decoration: const InputDecoration(
                labelText: 'QR Code',
                border: OutlineInputBorder(),
              ),
            ),
            const SizedBox(height: 24),
            SizedBox(
              width: double.infinity,
              height: 48,
              child: ElevatedButton(
                onPressed: _loading ? null : _scan,
                child: _loading ? const CircularProgressIndicator() : const Text('Scan'),
              ),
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
          ],
        ),
      ),
    );
  }
}
