import 'package:flutter_riverpod/flutter_riverpod.dart';
import '../models/conversation.dart';
import '../models/message.dart';
import '../services/message_service.dart';

class MessageState {
  final List<Conversation> conversations;
  final List<Message> currentMessages;
  final bool isLoadingConversations;
  final bool isLoadingMessages;
  final bool isSending;
  final String? error;
  final String? currentConversationId;

  MessageState({
    this.conversations = const [],
    this.currentMessages = const [],
    this.isLoadingConversations = false,
    this.isLoadingMessages = false,
    this.isSending = false,
    this.error,
    this.currentConversationId,
  });

  MessageState copyWith({
    List<Conversation>? conversations,
    List<Message>? currentMessages,
    bool? isLoadingConversations,
    bool? isLoadingMessages,
    bool? isSending,
    String? error,
    String? currentConversationId,
    bool clearError = false,
  }) {
    return MessageState(
      conversations: conversations ?? this.conversations,
      currentMessages: currentMessages ?? this.currentMessages,
      isLoadingConversations: isLoadingConversations ?? this.isLoadingConversations,
      isLoadingMessages: isLoadingMessages ?? this.isLoadingMessages,
      isSending: isSending ?? this.isSending,
      error: clearError ? null : (error ?? this.error),
      currentConversationId: currentConversationId ?? this.currentConversationId,
    );
  }
}

class MessageNotifier extends StateNotifier<MessageState> {
  final MessageService _service = MessageService();
  bool _conversationsInFlight = false;
  bool _messagesInFlight = false;

  MessageNotifier() : super(MessageState()) {
    fetchConversations();
  }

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
    return x.id == y.id && x.content == y.content && x.senderId == y.senderId;
  }

  Future<void> fetchConversations({bool silent = false}) async {
    if (_conversationsInFlight) return;
    _conversationsInFlight = true;
    if (!silent) {
      state = state.copyWith(isLoadingConversations: true, clearError: true);
    }
    try {
      final conversations = await _service.getConversations();
      if (!silent || !_sameConversations(state.conversations, conversations)) {
        state = state.copyWith(
          conversations: conversations,
          isLoadingConversations: false,
        );
      } else {
        state = state.copyWith(isLoadingConversations: false);
      }
    } catch (e) {
      state = state.copyWith(
        isLoadingConversations: false,
        error: silent ? state.error : e.toString(),
      );
    } finally {
      _conversationsInFlight = false;
    }
  }

  Future<void> fetchMessages(String conversationId, {bool silent = false}) async {
    if (_messagesInFlight) return;
    _messagesInFlight = true;
    if (!silent) {
      state = state.copyWith(
        isLoadingMessages: true,
        currentConversationId: conversationId,
        clearError: true,
      );
    } else {
      state = state.copyWith(currentConversationId: conversationId);
    }
    try {
      final messages = await _service.getMessages(conversationId);
      if (!silent || !_sameMessages(state.currentMessages, messages)) {
        state = state.copyWith(
          currentMessages: messages,
          isLoadingMessages: false,
        );
      } else {
        state = state.copyWith(isLoadingMessages: false);
      }
    } catch (e) {
      state = state.copyWith(
        isLoadingMessages: false,
        error: silent ? state.error : e.toString(),
      );
    } finally {
      _messagesInFlight = false;
    }
  }

  Future<String?> startConversation({
    required String receiverId,
    String? propertyId,
  }) async {
    try {
      final conversationId = await _service.createConversation(
        receiverId: receiverId,
        propertyId: propertyId,
      );
      await fetchConversations();
      return conversationId;
    } catch (e) {
      state = state.copyWith(error: e.toString());
      return null;
    }
  }

  Future<void> sendMessage({
    required String receiverId,
    String? propertyId,
    required String message,
  }) async {
    state = state.copyWith(isSending: true, clearError: true);
    try {
      final sent = await _service.sendMessage(
        receiverId: receiverId,
        propertyId: propertyId,
        message: message,
      );
      state = state.copyWith(
        currentMessages: [...state.currentMessages, sent],
        isSending: false,
      );
    } catch (e) {
      state = state.copyWith(
        isSending: false,
        error: e.toString(),
      );
    }
  }

  void clearMessages() {
    state = state.copyWith(
      currentMessages: [],
      currentConversationId: null,
    );
  }
}

final messageProvider = StateNotifierProvider<MessageNotifier, MessageState>((ref) {
  return MessageNotifier();
});
