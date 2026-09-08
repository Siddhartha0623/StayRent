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
    final data = _api.extractData(response);
    final results = data is List
        ? data
        : data is Map<String, dynamic>
            ? data['items'] ?? data['results'] ?? <dynamic>[]
            : <dynamic>[];
    return (results as List)
        .map((json) => Conversation.fromJson(json is Map<String, dynamic> ? json : <String, dynamic>{}))
        .toList();
  }

  Future<List<Message>> getMessages(int conversationId, {int page = 1}) async {
    final response = await _api.get(
      ApiConstants.conversationMessages(conversationId.toString()),
      queryParameters: {'page': page},
    );
    final data = _api.extractData(response);
    final results = data is List
        ? data
        : data is Map<String, dynamic>
            ? data['items'] ?? data['results'] ?? <dynamic>[]
            : <dynamic>[];
    return (results as List)
        .map((json) => Message.fromJson(json is Map<String, dynamic> ? json : <String, dynamic>{}))
        .toList();
  }

  Future<Message> sendMessage({
    required int receiverId,
    required String content,
    int? propertyId,
  }) async {
    final payload = <String, dynamic>{
      'receiver_id': receiverId,
      'message': content,
    };
    if (propertyId != null) {
      payload['property_id'] = propertyId;
    }

    final response = await _api.post(
      ApiConstants.sendMessage,
      data: payload,
    );
    _api.extractData(response);
    return Message.fromJson(<String, dynamic>{
      'id': 0,
      'sender_id': 0,
      'receiver_id': receiverId,
      'message': content,
      'is_read': true,
    });
  }
}
