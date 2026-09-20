import 'dart:async';
import 'package:dio/dio.dart';
import 'package:flutter/foundation.dart';
import '../config/constants.dart';
import '../utils/storage.dart';

class ApiException implements Exception {
  final String message;
  final int statusCode;
  final Map<String, dynamic>? errors;

  ApiException({
    required this.message,
    required this.statusCode,
    this.errors,
  });

  @override
  String toString() => message;
}

class ApiService {
  static final ApiService _instance = ApiService._internal();
  factory ApiService() => _instance;

  /// Fires when an authenticated request returns 401 and the local session is
  /// cleared, so auth state can react (e.g. redirect to the login screen).
  static final StreamController<void> _sessionExpired = StreamController.broadcast();
  static Stream<void> get onSessionExpired => _sessionExpired.stream;

  static bool _wipingSession = false;

  late final Dio _dio;

  ApiService._internal() {
    _dio = Dio(
      BaseOptions(
        baseUrl: ApiConstants.baseUrl,
        connectTimeout: const Duration(seconds: 30),
        receiveTimeout: const Duration(seconds: 60),
        sendTimeout: const Duration(seconds: 30),
        headers: {
          'Content-Type': 'application/json',
          'Accept': 'application/json',
        },
      ),
    );

    _dio.interceptors.add(
      InterceptorsWrapper(
        onRequest: (options, handler) async {
          final token = await StorageService.getToken();
          if (token != null) {
            options.headers['Authorization'] = 'Bearer $token';
          }
          if (kDebugMode) {
            debugPrint('REQUEST[${options.method}] => ${options.uri}');
            if (options.data != null) debugPrint('BODY: ${options.data}');
          }
          handler.next(options);
        },
        onResponse: (response, handler) {
          if (kDebugMode) {
            debugPrint('RESPONSE[${response.statusCode}] => ${response.requestOptions.uri}');
          }
          handler.next(response);
        },
        onError: (error, handler) async {
          if (kDebugMode) {
            debugPrint('ERROR[${error.response?.statusCode}] => ${error.requestOptions.uri}');
            debugPrint('MESSAGE: ${error.message}');
          }

          if (error.response?.statusCode == 401) {
            await _handleSessionFailure(error);
          }

          handler.next(error);
        },
      ),
    );
  }

  /// Clears the local session for a 401 that invalidated an authenticated
  /// request. Public-endpoint 401s (login, OTP, etc.) never destroy an
  /// existing valid session. Concurrent 401s are coalesced.
  static Future<void> _handleSessionFailure(DioException error) async {
    if (error.requestOptions.headers['Authorization'] == null) return;
    if (await StorageService.getToken() == null) return;
    if (_wipingSession) return;
    _wipingSession = true;
    try {
      await StorageService.clearToken();
      await StorageService.clearUser();
      if (!_sessionExpired.isClosed) {
        _sessionExpired.add(null);
      }
    } finally {
      _wipingSession = false;
    }
  }

  /// Extract data from the API response wrapper.
  /// Backend returns: { "success": bool, "message": string, "data": mixed }
  dynamic extractData(Response response) {
    final body = response.data;
    if (body is Map<String, dynamic> && body.containsKey('data')) {
      return body['data'];
    }
    return body;
  }

  /// Extract error message from the API error response.
  String extractErrorMessage(Response response) {
    final body = response.data;
    if (body is Map<String, dynamic>) {
      return body['message'] ?? 'An error occurred';
    }
    return 'An error occurred';
  }

  /// Extract validation errors from the API error response.
  Map<String, dynamic>? extractErrors(Response response) {
    final body = response.data;
    if (body is Map<String, dynamic> && body['errors'] is Map) {
      return Map<String, dynamic>.from(body['errors']);
    }
    return null;
  }

  Future<Response> get(String path, {Map<String, dynamic>? queryParameters}) async {
    try {
      return await _dio.get(path, queryParameters: queryParameters);
    } on DioException catch (e) {
      throw _handleError(e);
    }
  }

  Future<Response> post(String path, {dynamic data}) async {
    try {
      return await _dio.post(path, data: data);
    } on DioException catch (e) {
      throw _handleError(e);
    }
  }

  Future<Response> put(String path, {dynamic data}) async {
    try {
      return await _dio.put(path, data: data);
    } on DioException catch (e) {
      throw _handleError(e);
    }
  }

  Future<Response> patch(String path, {dynamic data}) async {
    try {
      return await _dio.patch(path, data: data);
    } on DioException catch (e) {
      throw _handleError(e);
    }
  }

  Future<Response> delete(String path) async {
    try {
      return await _dio.delete(path);
    } on DioException catch (e) {
      throw _handleError(e);
    }
  }

  Future<Response> upload(String path, FormData formData) async {
    try {
      return await _dio.post(
        path,
        data: formData,
        options: Options(contentType: 'multipart/form-data'),
      );
    } on DioException catch (e) {
      throw _handleError(e);
    }
  }

  ApiException _handleError(DioException e) {
    if (e.response != null && e.response?.data != null) {
      final data = e.response!.data;
      if (data is Map<String, dynamic>) {
        final message = data['message'] ?? 'An error occurred';
        final errors = data['errors'] is Map
            ? Map<String, dynamic>.from(data['errors'])
            : null;
        return ApiException(
          message: message.toString(),
          statusCode: e.response?.statusCode ?? 500,
          errors: errors,
        );
      }
      return ApiException(
        message: data.toString(),
        statusCode: e.response?.statusCode ?? 500,
      );
    }
    switch (e.type) {
      case DioExceptionType.connectionTimeout:
      case DioExceptionType.sendTimeout:
      case DioExceptionType.receiveTimeout:
        return ApiException(message: 'Connection timed out. Please try again.', statusCode: 408);
      case DioExceptionType.connectionError:
        return ApiException(message: 'No internet connection.', statusCode: 0);
      default:
        return ApiException(message: 'An unexpected error occurred.', statusCode: 500);
    }
  }
}
