import 'package:dio/dio.dart';
import '../config/constants.dart';
import '../models/conversation.dart';
import '../models/message.dart';
import 'api_service.dart';

class MessageService {
  final ApiService _api = ApiService();

  Future<List<Conversation>> getConversations() async {
    try {
      final response = await _api.get(ApiConstants.conversations);
      final data = _api.extractData(response);
      if (data is List) {
        return data.map((json) => Conversation.fromJson(json)).toList();
      }
      if (data is Map && data['items'] != null) {
        return (data['items'] as List).map((json) => Conversation.fromJson(json)).toList();
      }
      if (data is Map && data['results'] != null) {
        return (data['results'] as List).map((json) => Conversation.fromJson(json)).toList();
      }
      return [];
    } on DioException catch (e) {
      throw _handleError(e);
    }
  }

  Future<List<Message>> getMessages(String conversationId) async {
    try {
      final response = await _api.get(ApiConstants.conversationMessages(conversationId));
      final data = _api.extractData(response);
      if (data is List) {
        return data.map((json) => Message.fromJson(json)).toList();
      }
      if (data is Map && data['items'] != null) {
        return (data['items'] as List).map((json) => Message.fromJson(json)).toList();
      }
      if (data is Map && data['results'] != null) {
        return (data['results'] as List).map((json) => Message.fromJson(json)).toList();
      }
      return [];
    } on DioException catch (e) {
      throw _handleError(e);
    }
  }

  Future<String> createConversation({
    required String receiverId,
    String? propertyId,
  }) async {
    try {
      final response = await _api.post(
        ApiConstants.conversationCreate,
        data: {
          'receiver_id': receiverId,
          if (propertyId != null) 'property_id': propertyId,
        },
      );
      final data = _api.extractData(response);
      final conversationId =
          data is Map<String, dynamic> ? data['conversation_id'] : null;
      if (conversationId == null) {
        throw Exception('Could not start conversation');
      }
      return conversationId.toString();
    } on DioException catch (e) {
      throw _handleError(e);
    }
  }

  Future<Message> sendMessage({
    required String receiverId,
    String? propertyId,
    required String message,
  }) async {
    try {
      final response = await _api.post(
        ApiConstants.sendMessage,
        data: {
          'receiver_id': receiverId,
          if (propertyId != null) 'property_id': propertyId,
          'message': message,
        },
      );
      final data = _api.extractData(response);
      return Message.fromJson(data is Map<String, dynamic> ? data : <String, dynamic>{}
        ..['content'] = message
        ..['message'] = message);
    } on DioException catch (e) {
      throw _handleError(e);
    }
  }

  String _handleError(DioException e) {
    if (e.response != null && e.response?.data != null) {
      final data = e.response!.data;
      if (data is Map<String, dynamic>) {
        return data['detail'] ?? data['message'] ?? 'An error occurred';
      }
    }
    return 'Failed to load messages';
  }
}
