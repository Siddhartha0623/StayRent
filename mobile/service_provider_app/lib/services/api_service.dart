import 'dart:async';
import 'package:dio/dio.dart';
import 'package:flutter/foundation.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import '../config/constants.dart';
import '../utils/storage.dart';

final apiServiceProvider = Provider<ApiService>((ref) => ApiService());

/// Fires when an authenticated request returns 401 and the local session is
/// cleared, so auth state can react (e.g. redirect to the login screen).
final StreamController<void> _sessionExpired = StreamController.broadcast();
Stream<void> get onSessionExpired => _sessionExpired.stream;
bool _wipingSession = false;

class ApiException implements Exception {
  final String message;
  final int? statusCode;
  final Map<String, dynamic>? errors;

  ApiException(this.message, {this.statusCode, this.errors});

  @override
  String toString() => message;
}

class ApiService {
  late final Dio _dio;

  ApiService() {
    _dio = Dio(
      BaseOptions(
        baseUrl: ApiConstants.baseUrl,
        connectTimeout: const Duration(seconds: 30),
        receiveTimeout: const Duration(seconds: 30),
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
  Future<void> _handleSessionFailure(DioException error) async {
    if (error.requestOptions.headers['Authorization'] == null) return;
    if (await StorageService.getToken() == null) return;
    if (_wipingSession) return;
    _wipingSession = true;
    try {
      await StorageService.clearAll();
      if (!_sessionExpired.isClosed) {
        _sessionExpired.add(null);
      }
    } finally {
      _wipingSession = false;
    }
  }

  Dio get dio => _dio;

  /// Extract data from the API response wrapper.
  dynamic extractData(Response response) {
    final body = response.data;
    if (body is Map<String, dynamic> && body.containsKey('data')) {
      return body['data'];
    }
    return body;
  }

  String extractErrorMessage(Response response) {
    final body = response.data;
    if (body is Map<String, dynamic>) {
      return body['message'] ?? 'An error occurred';
    }
    return 'An error occurred';
  }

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

  Future<Response> uploadFile(String path, String filePath,
      {String fieldName = 'file', Map<String, dynamic>? extraData}) async {
    try {
      final formData = FormData.fromMap({
        fieldName: await MultipartFile.fromFile(filePath),
        ...?extraData,
      });
      return await _dio.post(path, data: formData);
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
          message.toString(),
          statusCode: e.response?.statusCode,
          errors: errors,
        );
      }
      return ApiException(
        data.toString(),
        statusCode: e.response?.statusCode,
      );
    }
    switch (e.type) {
      case DioExceptionType.connectionTimeout:
      case DioExceptionType.sendTimeout:
      case DioExceptionType.receiveTimeout:
        return ApiException('Connection timeout.', statusCode: 408);
      case DioExceptionType.connectionError:
        return ApiException('No internet connection.', statusCode: 0);
      default:
        return ApiException('An unexpected error occurred.', statusCode: 500);
    }
  }
}
