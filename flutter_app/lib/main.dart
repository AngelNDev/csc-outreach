import 'package:flutter/material.dart';
import 'screens/dashboard_screen.dart';
import 'screens/login_screen.dart';
import 'services/api_service.dart';
import 'theme/app_theme.dart';

void main() {
  WidgetsFlutterBinding.ensureInitialized();
  runApp(const CSCOutreachApp());
}

class CSCOutreachApp extends StatelessWidget {
  const CSCOutreachApp({super.key});

  Future<ApiService> _createApi() => ApiService.create();

  @override
  Widget build(BuildContext context) {
    return MaterialApp(
      title: 'CSC Outreach',
      debugShowCheckedModeBanner: false,
      theme: buildTheme(),
      home: FutureBuilder<ApiService>(
        future: _createApi(),
        builder: (context, snap) {
          if (snap.connectionState != ConnectionState.done) {
            return const Scaffold(body: Center(child: CircularProgressIndicator()));
          }
          if (snap.hasError || !snap.hasData) {
            return Scaffold(
              body: Center(
                child: Padding(
                  padding: const EdgeInsets.all(24),
                  child: Text('Failed to start app: ${snap.error ?? "unknown error"}'),
                ),
              ),
            );
          }
          final api = snap.data!;
          if (api.token == null || api.token!.isEmpty) {
            return LoginScreen(api: api);
          }
          return DashboardScreen(api: api);
        },
      ),
    );
  }
}
