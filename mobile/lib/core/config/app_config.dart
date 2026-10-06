/// Build-time configuration. Override with --dart-define=API_BASE_URL=...
/// Android emulator: http://10.0.2.2:8010/api/v1 — iOS simulator: http://127.0.0.1:8010/api/v1
class AppConfig {
  const AppConfig._();

  static const String apiBaseUrl = String.fromEnvironment(
    'API_BASE_URL',
    defaultValue: 'http://127.0.0.1:8010/api/v1',
  );
}
