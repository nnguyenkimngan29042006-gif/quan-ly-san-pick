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
                            if (!$past) {
                                foreach ($courtBookings as $booking) {
                                    if ($booking['start_at'] < $slotEnd && $booking['end_at'] > $slotStart) {
                                        $bookingKey = (int) $booking['id'];
                                        $slotStatus = $booking['status'];
                                        break;
                                    }
                                }
                            }
                            $courtSlots[] = ['past' => $past, 'booking' => $bookingKey, 'status' => $slotStatus];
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
                                $slotStatus = $courtSlots[$index]['status'];
                                $statusText = $slotStatus ? booking_status_label($slotStatus) : '';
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
                            ?>
                                <td class="timeline-cell <?= $past ? 'timeline-cell--past' : ($occupied ? 'timeline-cell--booked' . $statusClass : 'timeline-cell--free') ?>"<?= $span > 1 ? ' colspan="' . $span . '"' : '' ?>>
                                    <?php if ($past): ?>
                                        <span class="timeline-state" title="Giờ đã qua"><span class="visually-hidden"><?= e($label) ?>, đã qua</span></span>
                                    <?php elseif ($occupied): ?>
                                        <span class="timeline-state" title="<?= e($label . ', ' . $statusText) ?>"><span class="visually-hidden"><?= e($label . ', ' . $statusText) ?></span><?php if ($span >= 2): ?><span class="timeline-booking-label" aria-hidden="true"><?= e($slotStatus === 'confirmed' ? $startClock . '–' . $endClock : $statusText) ?></span><?php endif; ?></span>
                                    <?php else: ?>
                                        <button class="timeline-slot" type="button" data-slot-index="<?= $index ?>" aria-pressed="false" aria-label="<?= e($label) ?>, trống"></button>
                                    <?php endif; ?>
                                </td>
                                <?php $index += $span - 1; ?>
                            <?php endfor; ?>
                        </tr>
                    <?php endforeach; ?>
