import type { NewNotification, NotificationRecord, NotificationStore } from './notification-store.js';

/** Store used by tests and by NOTIFIER_STORE=memory. Same uniqueness rule as the MySQL store. */
export class InMemoryNotificationStore implements NotificationStore {
  readonly notifications: NotificationRecord[] = [];

  constructor(private readonly now: () => Date = () => new Date()) {}

  async insert(notification: NewNotification): Promise<NotificationRecord | null> {
    const duplicate = this.notifications.some((n) => n.userId === notification.userId && n.reminderKey === notification.reminderKey);

    if (duplicate) {
      return null;
    }

    const record = { ...notification, createdAt: this.now() };
    this.notifications.push(record);

    return { ...record };
  }

  async forUser(userId: number, limit: number): Promise<NotificationRecord[]> {
    return this.notifications
      .filter((n) => n.userId === userId)
      .sort((a, b) => b.createdAt.getTime() - a.createdAt.getTime() || b.at.getTime() - a.at.getTime())
      .slice(0, limit)
      .map((n) => ({ ...n }));
  }

  async setDelivered(id: string, delivered: boolean): Promise<void> {
    const notification = this.notifications.find((n) => n.id === id);

    if (notification) {
      notification.delivered = delivered;
    }
  }

  async prune(before: Date): Promise<number> {
    const keep = this.notifications.filter((n) => n.createdAt >= before);
    const removed = this.notifications.length - keep.length;
    this.notifications.splice(0, this.notifications.length, ...keep);

    return removed;
  }

  async ping(): Promise<void> {}

  async close(): Promise<void> {}
}
