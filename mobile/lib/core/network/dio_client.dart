import 'package:dio/dio.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../config/app_config.dart';
import '../l10n/locale_controller.dart';
import '../storage/token_storage.dart';
import 'api_exception.dart';

/// Incremented whenever the API answers 401 on an authenticated request.
/// The auth controller listens and drops the session (avoids a provider cycle).
final sessionExpiredProvider = StateProvider<int>((ref) => 0);

/// Single Dio instance. Only data sources may use it — never widgets.
final dioProvider = Provider<Dio>((ref) {
  final dio = Dio(
    BaseOptions(
      baseUrl: AppConfig.apiBaseUrl,
      connectTimeout: const Duration(seconds: 10),
      receiveTimeout: const Duration(seconds: 20),
      headers: {'Accept': 'application/json'},
    ),
  );
  final storage = ref.watch(tokenStorageProvider);
  dio.interceptors.add(
    InterceptorsWrapper(
      onRequest: (options, handler) async {
        options.headers['Accept-Language'] = effectiveLanguageCode(
          ref.read(localeProvider),
        );
        final token = await storage.read();
        if (token != null) {
          options.headers['Authorization'] = 'Bearer $token';
        }
        handler.next(options);
      },
      onError: (error, handler) {
        final api = ApiException.fromResponseBody(
          error.response?.data,
          error.response?.statusCode,
        );
        final hadToken = error.requestOptions.headers['Authorization'] != null;
        if (api.isUnauthenticated && hadToken) {
          ref.read(sessionExpiredProvider.notifier).state++;
        }
        handler.reject(
          DioException(
            requestOptions: error.requestOptions,
            response: error.response,
            type: error.type,
            error: api,
          ),
        );
      },
    ),
  );
  return dio;
});
