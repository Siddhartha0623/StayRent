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
      receiverName: json['receiver_name'] ?? 'Student',
      receiverPhoto: json['receiver_photo'],
      propertyId: json['property_id'],
      propertyTitle: json['property_title'],
      lastMessage: json['last_message'],
      lastMessageTime: json['last_message_time'],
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
