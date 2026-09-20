class Conversation {
  final int id;
  final int senderId;
  final int receiverId;
  final String receiverName;
  final String? receiverPhoto;
  final int? propertyId;
  final String? propertyTitle;
  final String? lastMessage;
  final String? lastMessageTime;
  final int unreadCount;

  Conversation({
    required this.id,
    required this.senderId,
    required this.receiverId,
    required this.receiverName,
    this.receiverPhoto,
    this.propertyId,
    this.propertyTitle,
    this.lastMessage,
    this.lastMessageTime,
    this.unreadCount = 0,
  });

  factory Conversation.fromJson(Map<String, dynamic> json) {
    return Conversation(
      id: json['id'] ?? 0,
      senderId: json['sender_id'] ?? 0,
      receiverId: json['receiver_id'] ?? 0,
      receiverName: json['receiver_name'] ?? json['other_user_name'] ?? 'Student',
      receiverPhoto: json['receiver_photo'] ?? json['other_user_photo'],
      propertyId: json['property_id'],
      propertyTitle: json['property_title'] != null
          ? json['property_title']
          : json['property'] is Map<String, dynamic>
              ? (json['property'] as Map<String, dynamic>)['title']
              : null,
      lastMessage: json['last_message'],
      lastMessageTime: json['last_message_time'] ?? json['last_message_at'],
      unreadCount: json['unread_count'] ?? 0,
    );
  }

  Map<String, dynamic> toJson() => {
    'id': id,
    'sender_id': senderId,
    'receiver_id': receiverId,
    'receiver_name': receiverName,
    'property_title': propertyTitle,
    'last_message': lastMessage,
    'unread_count': unreadCount,
  };
}
