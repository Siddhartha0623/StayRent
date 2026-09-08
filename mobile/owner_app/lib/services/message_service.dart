import '../config/constants.dart';
import '../models/conversation.dart';
import '../models/message.dart';
import 'api_service.dart';

class MessageService {
  final _api = ApiService();

  Future<List<Conversation>> getConversations() async {
    final response = await _api.get(ApiConstants.conversations);
    final data = _api.extractData(response);
    if (data is List) return data.map((e) => Conversation.fromJson(e)).toList();
    if (data is Map && data['items'] != null) {
      return (data['items'] as List).map((e) => Conversation.fromJson(e)).toList();
    }
    return [];
  }

  Future<List<Message>> getMessages(String conversationId) async {
    final response = await _api.get(ApiConstants.conversationMessages(conversationId));
    final data = _api.extractData(response);
    if (data is List) return data.map((e) => Message.fromJson(e)).toList();
    if (data is Map && data['items'] != null) {
      return (data['items'] as List).map((e) => Message.fromJson(e)).toList();
    }
    return [];
  }

  Future<Map<String, dynamic>> sendMessage(int receiverId, String message, {int? propertyId}) async {
    final response = await _api.post(ApiConstants.sendMessage, data: {
      'receiver_id': receiverId,
      'message': message,
      if (propertyId != null) 'property_id': propertyId,
    });
    return response.data;
  }
}
