import 'package:flutter_riverpod/flutter_riverpod.dart';
import '../models/conversation.dart';
import '../models/message.dart';
import '../services/message_service.dart';

class MessageState {
  final List<Conversation> conversations;
  final List<Message> currentMessages;
  final bool loading;
  final String? error;

  MessageState({
    this.conversations = const [],
    this.currentMessages = const [],
    this.loading = false,
    this.error,
  });

  MessageState copyWith({
    List<Conversation>? conversations,
    List<Message>? currentMessages,
    bool? loading,
    String? error,
  }) {
    return MessageState(
      conversations: conversations ?? this.conversations,
      currentMessages: currentMessages ?? this.currentMessages,
      loading: loading ?? this.loading,
      error: error,
    );
  }
}

class MessageNotifier extends StateNotifier<MessageState> {
  final _service = MessageService();

  MessageNotifier() : super(MessageState());

  Future<void> fetchConversations() async {
    state = state.copyWith(loading: true);
    try {
      final convos = await _service.getConversations();
      state = state.copyWith(conversations: convos, loading: false);
    } catch (e) {
      state = state.copyWith(loading: false, error: e.toString());
    }
  }

  Future<void> fetchMessages(String conversationId) async {
    state = state.copyWith(loading: true);
    try {
      final messages = await _service.getMessages(conversationId);
      state = state.copyWith(currentMessages: messages, loading: false);
    } catch (e) {
      state = state.copyWith(loading: false, error: e.toString());
    }
  }

  Future<void> sendMessage(int receiverId, String message, {int? propertyId}) async {
    try {
      await _service.sendMessage(receiverId, message, propertyId: propertyId);
      final newMsg = Message(
        id: 0,
        conversationId: 0,
        senderId: 0,
        message: message,
        isRead: true,
        createdAt: DateTime.now().toIso8601String(),
      );
      state = state.copyWith(
        currentMessages: [...state.currentMessages, newMsg],
      );
    } catch (e) {
      state = state.copyWith(error: e.toString());
    }
  }
}

final messageProvider = StateNotifierProvider<MessageNotifier, MessageState>((ref) {
  return MessageNotifier();
});
