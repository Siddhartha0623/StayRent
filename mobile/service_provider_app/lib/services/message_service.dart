import 'package:flutter_riverpod/flutter_riverpod.dart';
import '../config/constants.dart';
import '../models/conversation.dart';
import '../models/message.dart';
import 'api_service.dart';

final messageServiceProvider = Provider<MessageService>((ref) {
  return MessageService(ref.read(apiServiceProvider));
});

class MessageService {
  final ApiService _api;

  MessageService(this._api);

  Future<List<Conversation>> getConversations() async {
    final response = await _api.get(ApiConstants.conversations);
    final data = response.data;
    final results = data is Map<String, dynamic> ? data['results'] ?? [] : data;
    return (results as List)
        .map((json) => Conversation.fromJson(json))
        .toList();
  }

  Future<List<Message>> getMessages(int conversationId, {int page = 1}) async {
    final response = await _api.get(
      ApiConstants.conversationMessages(conversationId.toString()),
      queryParameters: {'page': page},
    );
    final data = response.data;
    final results = data is Map<String, dynamic> ? data['results'] ?? [] : data;
    return (results as List)
        .map((json) => Message.fromJson(json))
        .toList();
  }

  Future<Message> sendMessage({
    required int receiverId,
    required String content,
    int? propertyId,
  }) async {
    final payload = <String, dynamic>{
      'receiver': receiverId,
      'content': content,
    };
    if (propertyId != null) {
      payload['property'] = propertyId;
    }

    final response = await _api.post(
      ApiConstants.sendMessage,
      data: payload,
    );
    return Message.fromJson(response.data);
  }
}
