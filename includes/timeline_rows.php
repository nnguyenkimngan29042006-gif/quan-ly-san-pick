                    <?php foreach ($visibleCourts as $court):
                        $courtBookings = $bookingsByCourt[(int) $court['id']] ?? [];
                        $courtSlots = [];
                        for ($index = 0; $index < $slotCount; $index++) {
                            $startMinute = $gridStart + $index * 30;
                            $endMinute = $startMinute + 30;
                            $slotStart = $day->modify('+' . $startMinute . ' minutes')->format('Y-m-d H:i:s');
                            $slotEnd = $day->modify('+' . $endMinute . ' minutes')->format('Y-m-d H:i:s');
                            $past = $slotStart <= $now;
                            $bookingKey = null;
                            $slotStatus = null;
                            $bookingName = null;
                            if (!$past || $showBookingNames) {
                                foreach ($courtBookings as $booking) {
                                    if ($booking['start_at'] < $slotEnd && $booking['end_at'] > $slotStart) {
                                        $bookingKey = (int) $booking['id'];
                                        $slotStatus = $booking['status'];
                                        $bookingName = $showBookingNames ? (string) ($booking['customer_name'] ?? '') : null;
                                        break;
                                    }
                                }
                            }
                            $courtSlots[] = ['past' => $past, 'booking' => $bookingKey, 'status' => $slotStatus, 'customer_name' => $bookingName];
                        }
                    ?>
                        <tr data-court-id="<?= (int) $court['id'] ?>" data-court-name="<?= e($court['name']) ?>" data-rate="<?= e((string) $court['hourly_rate']) ?>">
                            <th class="timeline-court-heading timeline-court-name" scope="row" title="<?= e($court['name'] . ' · ' . $court['code'] . ' · ' . format_money($court['hourly_rate']) . '/giờ') ?>">
                                <strong><?= e($court['name']) ?></strong>
                                <small><?= e($court['code']) ?></small>
                            </th>
                            <?php for ($index = 0; $index < $slotCount; $index++):
                                $startClock = timeline_clock($gridStart + $index * 30);
                                $past = $courtSlots[$index]['past'];
                                $occupied = $courtSlots[$index]['booking'] !== null;
                                $pastOnly = $past && !$occupied;
                                $slotStatus = $courtSlots[$index]['status'];
                                $statusText = $slotStatus ? booking_status_label($slotStatus) : '';
                                $bookingName = $showBookingNames && $occupied
                                    ? trim((string) ($courtSlots[$index]['customer_name'] ?? '')) : '';
                                if ($showBookingNames && $occupied && $bookingName === '') {
                                    $bookingName = 'Khách hàng';
                                }
                                $statusClass = $slotStatus === 'awaiting_payment' ? ' timeline-cell--awaiting' : ($slotStatus === 'pending' ? ' timeline-cell--pending' : '');
                                $span = 1;
                                if ($occupied) {
                                    while ($index + $span < $slotCount
                                        && $courtSlots[$index + $span]['booking'] === $courtSlots[$index]['booking']) {
                                        $span++;
                                    }
                                }
                                $endClock = timeline_clock($gridStart + ($index + $span) * 30);
                                $label = $court['name'] . ', ' . $startClock . ' đến ' . $endClock;
                                $bookingDescription = $label . ', ' . $statusText
                                    . ($showBookingNames && $occupied ? ', khách đặt: ' . $bookingName : '');
                            ?>
                                <td class="timeline-cell <?= $pastOnly ? 'timeline-cell--past' : ($occupied ? 'timeline-cell--booked' . $statusClass : 'timeline-cell--free') ?>"<?= $span > 1 ? ' colspan="' . $span . '"' : '' ?>>
                                    <?php if ($pastOnly): ?>
                                        <span class="timeline-state" title="Giờ đã qua"><span class="visually-hidden"><?= e($label) ?>, đã qua</span></span>
                                    <?php elseif ($occupied): ?>
                                        <?php $bookingHref = ($role === 'staff' ? 'staff_booking_view.php' : 'booking_view.php') . '?id=' . (int) $courtSlots[$index]['booking']; ?>
                                        <?php if ($showBookingNames): ?>
                                            <a class="timeline-state timeline-booking-link" href="<?= e($bookingHref) ?>" title="<?= e($bookingDescription) ?>" aria-label="Xem lượt đặt: <?= e($bookingDescription) ?>">
                                        <?php else: ?>
                                            <span class="timeline-state" title="<?= e($bookingDescription) ?>">
                                        <?php endif; ?>
                                            <span class="visually-hidden"><?= e($bookingDescription) ?></span>
                                            <?php if ($showBookingNames): ?>
                                                <span class="timeline-booking-label timeline-booking-label--name" aria-hidden="true">
                                                    <strong class="timeline-booking-name"><?= e($bookingName) ?></strong>
                                                    <?php if ($span >= 2): ?><small class="timeline-booking-meta"><?= e($slotStatus === 'confirmed' ? $startClock . '–' . $endClock : $statusText) ?></small><?php endif; ?>
                                                </span>
                                            <?php elseif ($span >= 2): ?>
                                                <span class="timeline-booking-label" aria-hidden="true"><?= e($slotStatus === 'confirmed' ? $startClock . '–' . $endClock : $statusText) ?></span>
                                            <?php endif; ?>
                                        <?= $showBookingNames ? '</a>' : '</span>' ?>
                                    <?php else: ?>
                                        <button class="timeline-slot" type="button" data-slot-index="<?= $index ?>" aria-pressed="false" aria-label="<?= e($label) ?>, trống"></button>
                                    <?php endif; ?>
                                </td>
                                <?php $index += $span - 1; ?>
                            <?php endfor; ?>
                        </tr>
                    <?php endforeach; ?>
