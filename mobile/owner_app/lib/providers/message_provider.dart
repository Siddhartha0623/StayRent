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
  bool _conversationsInFlight = false;
  bool _messagesInFlight = false;

  MessageNotifier() : super(MessageState());

  static bool _sameConversations(List<Conversation> a, List<Conversation> b) {
    if (a.length != b.length) return false;
    for (var i = 0; i < a.length; i++) {
      if (a[i].id != b[i].id ||
          a[i].unreadCount != b[i].unreadCount ||
          a[i].lastMessage != b[i].lastMessage ||
          a[i].lastMessageTime != b[i].lastMessageTime) {
        return false;
      }
    }
    return true;
  }

  static bool _sameMessages(List<Message> a, List<Message> b) {
    if (a.length != b.length) return false;
    if (a.isEmpty) return true;
    final x = a.last, y = b.last;
    return x.id == y.id && x.message == y.message && x.senderId == y.senderId;
  }

  Future<void> fetchConversations({bool silent = false}) async {
    if (_conversationsInFlight) return;
    _conversationsInFlight = true;
    if (!silent) state = state.copyWith(loading: true);
    try {
      final convos = await _service.getConversations();
      if (!silent || !_sameConversations(state.conversations, convos)) {
        state = state.copyWith(conversations: convos, loading: false);
      } else {
        state = state.copyWith(loading: false);
      }
    } catch (e) {
      state = state.copyWith(loading: false, error: silent ? state.error : e.toString());
    } finally {
      _conversationsInFlight = false;
    }
  }

  Future<void> fetchMessages(String conversationId, {bool silent = false}) async {
    if (_messagesInFlight) return;
    _messagesInFlight = true;
    if (!silent) state = state.copyWith(loading: true);
    try {
      final messages = await _service.getMessages(conversationId);
      if (!silent || !_sameMessages(state.currentMessages, messages)) {
        state = state.copyWith(currentMessages: messages, loading: false);
      } else {
        state = state.copyWith(loading: false);
      }
    } catch (e) {
      state = state.copyWith(loading: false, error: silent ? state.error : e.toString());
    } finally {
      _messagesInFlight = false;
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
