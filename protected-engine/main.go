package main

import (
	"encoding/json"
	"errors"
	"fmt"
	"io"
	"os"
	"strconv"
	"strings"
	"time"
)

type engineRequest struct {
	Action  string          `json:"action"`
	Payload json.RawMessage `json:"payload"`
}

type engineResponse struct {
	Success bool        `json:"success"`
	Action  string      `json:"action,omitempty"`
	Data    interface{} `json:"data,omitempty"`
	Error   string      `json:"error,omitempty"`
	Code    string      `json:"code,omitempty"`
	Details interface{} `json:"details,omitempty"`
}

type engineError struct {
	Code    string
	Message string
	Details interface{}
}

func (e *engineError) Error() string {
	return e.Message
}

type orderPricePayload struct {
	CustomerType string          `json:"customer_type"`
	Items        []orderPriceItem `json:"items"`
}

type orderPriceItem struct {
	SKU       string  `json:"sku"`
	Qty       float64 `json:"qty"`
	UnitPrice float64 `json:"unit_price"`
}

type leadMutationPayload struct {
	Status                         string             `json:"status"`
	ArchiveReason                  *string            `json:"archive_reason"`
	TagsText                       string             `json:"tags_text"`
	FollowUp                       *string            `json:"follow_up"`
	FollowUpTime                   *string            `json:"follow_up_time"`
	LeadType                       *string            `json:"lead_type"`
	ExistingLead                   *leadMutationState `json:"existing_lead"`
	ActorID                        *int               `json:"actor_id"`
	ClosedStatuses                 []string           `json:"closed_statuses"`
	ArchiveReasonRequiredStatuses  []string           `json:"archive_reason_required_statuses"`
	Now                            string             `json:"now"`
}

type leadMutationState struct {
	Status        string  `json:"status"`
	LeadType      string  `json:"lead_type"`
	ClosedAt      *string `json:"closed_at"`
	ArchivedAt    *string `json:"archived_at"`
	ArchivedBy    *int    `json:"archived_by"`
	ArchiveReason *string `json:"archive_reason"`
}

type leadFollowUpPlanPayload struct {
	Lead             leadFollowUpState `json:"lead"`
	PreviousOwnerID  *int              `json:"previous_owner_id"`
	PreviousSignature *string          `json:"previous_signature"`
	ClosedStatuses   []string          `json:"closed_statuses"`
	Now              string            `json:"now"`
	TodayStart       string            `json:"today_start"`
}

type leadFollowUpState struct {
	ID         int     `json:"id"`
	OwnerID    *int    `json:"owner_id"`
	OwnerEmail string  `json:"owner_email"`
	Status     string  `json:"status"`
	FollowUpAt *string `json:"follow_up_at"`
}

type leadFilterPlanPayload struct {
	Filters          leadFilterInput `json:"filters"`
	AllowOwnerFilter bool            `json:"allow_owner_filter"`
	StatusValues     []string        `json:"status_values"`
	ClosedStatuses   []string        `json:"closed_statuses"`
	Priorities       []string        `json:"priorities"`
	LeadTypes        []string        `json:"lead_types"`
	SummaryScopes    []string        `json:"summary_scopes"`
	OpenStatusFilter string          `json:"open_status_filter"`
	Timezone         string          `json:"timezone"`
	EntryTimezone    string          `json:"entry_timezone"`
	Now              string          `json:"now"`
}

type leadFilterInput struct {
	Q             string `json:"q"`
	Status        string `json:"status"`
	Priority      string `json:"priority"`
	LeadType      string `json:"lead_type"`
	OwnerID       string `json:"owner_id"`
	Campaign      string `json:"campaign"`
	EntryFrom     string `json:"entry_from"`
	EntryTo       string `json:"entry_to"`
	FollowUpScope string `json:"follow_up_scope"`
	SummaryScope  string `json:"summary_scope"`
}

func main() {
	body, err := io.ReadAll(os.Stdin)
	if err != nil {
		writeFailure(&engineError{
			Code:    "stdin_read_failed",
			Message: "Failed to read protected engine input.",
		})
		return
	}

	var request engineRequest
	if err := json.Unmarshal(body, &request); err != nil {
		writeFailure(&engineError{
			Code:    "invalid_request_json",
			Message: "Invalid JSON request.",
		})
		return
	}

	request.Action = strings.TrimSpace(request.Action)
	if request.Action == "" {
		writeFailure(&engineError{
			Code:    "missing_action",
			Message: "Action is required.",
		})
		return
	}

	var data interface{}
	switch request.Action {
	case "calculate_order_price":
		data, err = handleCalculateOrderPrice(request.Payload)
	case "lead_mutation_rules":
		data, err = handleLeadMutationRules(request.Payload)
	case "lead_follow_up_plan":
		data, err = handleLeadFollowUpPlan(request.Payload)
	case "lead_filter_plan":
		data, err = handleLeadFilterPlan(request.Payload)
	default:
		err = &engineError{
			Code:    "unsupported_action",
			Message: fmt.Sprintf("Unsupported action: %s", request.Action),
		}
	}

	if err != nil {
		writeFailure(err)
		return
	}

	writeSuccess(request.Action, data)
}

func handleCalculateOrderPrice(raw json.RawMessage) (map[string]interface{}, error) {
	var payload orderPricePayload
	if err := decodePayload(raw, &payload); err != nil {
		return nil, err
	}

	subtotal := 0.0
	for _, item := range payload.Items {
		subtotal += item.Qty * item.UnitPrice
	}

	discountPercent := 0.0
	switch strings.ToLower(strings.TrimSpace(payload.CustomerType)) {
	case "gold":
		discountPercent = 10
	case "silver":
		discountPercent = 5
	}

	discountAmount := subtotal * (discountPercent / 100)
	total := subtotal - discountAmount

	return map[string]interface{}{
		"subtotal":         subtotal,
		"discount_percent": discountPercent,
		"discount_amount":  discountAmount,
		"total":            total,
	}, nil
}

func handleLeadMutationRules(raw json.RawMessage) (map[string]interface{}, error) {
	var payload leadMutationPayload
	if err := decodePayload(raw, &payload); err != nil {
		return nil, err
	}

	now, err := parseTimestamp(payload.Now)
	if err != nil {
		return nil, &engineError{
			Code:    "invalid_now",
			Message: "Invalid current timestamp.",
		}
	}

	status := strings.TrimSpace(payload.Status)
	reason := strings.TrimSpace(stringValue(payload.ArchiveReason))
	if contains(payload.ArchiveReasonRequiredStatuses, status) && reason == "" {
		return nil, &engineError{
			Code:    "archive_reason_required",
			Message: "Archive reason is required for the selected status.",
			Details: map[string]interface{}{
				"field":   "archive_reason",
				"message": "יש למלא סיבה לפני העברת הליד לארכיון.",
			},
		}
	}

	tags := splitTags(payload.TagsText)
	leadType := strings.TrimSpace(stringValue(payload.LeadType))
	if leadType == "" && payload.ExistingLead != nil {
		leadType = strings.TrimSpace(payload.ExistingLead.LeadType)
	}
	if leadType == "" {
		leadType = "new"
	}

	var followUpTime interface{}
	if strings.TrimSpace(stringValue(payload.FollowUp)) == "" {
		followUpTime = nil
	} else {
		followUpTime = nullableString(strings.TrimSpace(stringValue(payload.FollowUpTime)))
	}

	isClosedStatus := contains(payload.ClosedStatuses, status)
	wasClosedStatus := payload.ExistingLead != nil && contains(payload.ClosedStatuses, strings.TrimSpace(payload.ExistingLead.Status))

	var closedAt interface{}
	if !isClosedStatus {
		closedAt = nil
	} else if payload.ExistingLead == nil || !wasClosedStatus {
		closedAt = formatTimestamp(now)
	} else if parsed, ok := optionalFormattedTimestamp(payload.ExistingLead.ClosedAt); ok {
		closedAt = parsed
	} else {
		closedAt = formatTimestamp(now)
	}

	var archivedAt interface{}
	var archivedBy interface{}
	var archiveReason interface{}

	if !isClosedStatus {
		archivedAt = nil
		archivedBy = nil
		archiveReason = nil
	} else {
		switch {
		case payload.ExistingLead != nil && payload.ExistingLead.ArchivedAt != nil:
			archivedAt, _ = optionalFormattedTimestamp(payload.ExistingLead.ArchivedAt)
		case payload.ExistingLead != nil && payload.ExistingLead.ClosedAt != nil:
			archivedAt, _ = optionalFormattedTimestamp(payload.ExistingLead.ClosedAt)
		case closedAt != nil:
			archivedAt = closedAt
		default:
			archivedAt = formatTimestamp(now)
		}

		if payload.ExistingLead != nil && payload.ExistingLead.ArchivedBy != nil {
			archivedBy = *payload.ExistingLead.ArchivedBy
		} else if payload.ActorID != nil {
			archivedBy = *payload.ActorID
		} else {
			archivedBy = nil
		}

		if contains(payload.ArchiveReasonRequiredStatuses, status) {
			if reason == "" && payload.ExistingLead != nil {
				reason = strings.TrimSpace(stringValue(payload.ExistingLead.ArchiveReason))
			}
			archiveReason = nullableString(reason)
		} else {
			archiveReason = nil
		}
	}

	return map[string]interface{}{
		"tags":         tags,
		"lead_type":    leadType,
		"follow_up_time": followUpTime,
		"closed_at":    closedAt,
		"archived_at":  archivedAt,
		"archived_by":  archivedBy,
		"archive_reason": archiveReason,
	}, nil
}

func handleLeadFollowUpPlan(raw json.RawMessage) (map[string]interface{}, error) {
	var payload leadFollowUpPlanPayload
	if err := decodePayload(raw, &payload); err != nil {
		return nil, err
	}

	now, err := parseTimestamp(payload.Now)
	if err != nil {
		return nil, &engineError{
			Code:    "invalid_now",
			Message: "Invalid current timestamp.",
		}
	}

	todayStart, err := parseTimestamp(payload.TodayStart)
	if err != nil {
		return nil, &engineError{
			Code:    "invalid_today_start",
			Message: "Invalid start-of-day timestamp.",
		}
	}

	followUpAt, hasFollowUp, err := optionalTimestamp(payload.Lead.FollowUpAt)
	if err != nil {
		return nil, &engineError{
			Code:    "invalid_follow_up_at",
			Message: "Invalid follow-up timestamp.",
		}
	}

	var currentSignature interface{}
	if hasFollowUp {
		currentSignature = buildFollowUpSignature(payload.Lead.OwnerID, followUpAt)
	} else {
		currentSignature = nil
	}

	isClosedStatus := contains(payload.ClosedStatuses, strings.TrimSpace(payload.Lead.Status))
	previousSignature := strings.TrimSpace(stringValue(payload.PreviousSignature))
	if previousSignature != "" && currentSignature != nil && previousSignature == currentSignature && !isClosedStatus {
		return map[string]interface{}{
			"current_signature":             currentSignature,
			"should_skip":                   true,
			"delete_notification_owner_ids": []int{},
			"should_notify_owner":           false,
			"should_queue_mail":             false,
		}, nil
	}

	deleteOwnerIDs := uniquePositiveInts(payload.PreviousOwnerID, payload.Lead.OwnerID)

	if isClosedStatus || !hasFollowUp || payload.Lead.OwnerID == nil || followUpAt.Before(todayStart) {
		return map[string]interface{}{
			"current_signature":             currentSignature,
			"should_skip":                   false,
			"delete_notification_owner_ids": deleteOwnerIDs,
			"should_notify_owner":           false,
			"should_queue_mail":             false,
		}, nil
	}

	shouldQueueMail := strings.TrimSpace(payload.Lead.OwnerEmail) != "" && followUpAt.After(now)

	return map[string]interface{}{
		"current_signature":             currentSignature,
		"should_skip":                   false,
		"delete_notification_owner_ids": deleteOwnerIDs,
		"should_notify_owner":           true,
		"should_queue_mail":             shouldQueueMail,
	}, nil
}

func handleLeadFilterPlan(raw json.RawMessage) (map[string]interface{}, error) {
	var payload leadFilterPlanPayload
	if err := decodePayload(raw, &payload); err != nil {
		return nil, err
	}

	now, err := parseTimestamp(payload.Now)
	if err != nil {
		return nil, &engineError{
			Code:    "invalid_now",
			Message: "Invalid current timestamp.",
		}
	}

	appLocation := loadLocation(payload.Timezone)
	entryLocation := loadLocation(payload.EntryTimezone)
	today := now.In(appLocation).Format("2006-01-02")

	q := strings.TrimSpace(payload.Filters.Q)
	tokens := []string{}
	if q != "" {
		for _, token := range strings.Fields(q) {
			token = strings.TrimSpace(token)
			if token != "" {
				tokens = append(tokens, token)
			}
		}
		if len(tokens) <= 1 {
			tokens = []string{}
		}
	}

	statusMode := ""
	statusValue := ""
	switch {
	case payload.Filters.Status == payload.OpenStatusFilter:
		statusMode = "open"
	case contains(payload.StatusValues, payload.Filters.Status):
		statusMode = "exact"
		statusValue = payload.Filters.Status
	}

	priority := ""
	if contains(payload.Priorities, payload.Filters.Priority) {
		priority = payload.Filters.Priority
	}

	leadType := ""
	if contains(payload.LeadTypes, payload.Filters.LeadType) {
		leadType = payload.Filters.LeadType
	}

	ownerMode := ""
	var ownerID interface{}
	if payload.AllowOwnerFilter {
		switch strings.TrimSpace(payload.Filters.OwnerID) {
		case "":
		case "unassigned":
			ownerMode = "unassigned"
		default:
			if parsed, err := strconv.Atoi(strings.TrimSpace(payload.Filters.OwnerID)); err == nil {
				ownerMode = "exact"
				ownerID = parsed
			}
		}
	}

	campaign := strings.TrimSpace(payload.Filters.Campaign)
	followUpScope := ""
	if contains([]string{"today", "upcoming", "overdue", "none"}, payload.Filters.FollowUpScope) {
		followUpScope = payload.Filters.FollowUpScope
	}

	summaryScope := ""
	if payload.AllowOwnerFilter && contains(payload.SummaryScopes, payload.Filters.SummaryScope) {
		summaryScope = payload.Filters.SummaryScope
	}

	entryFrom := normalizeEntryDate(payload.Filters.EntryFrom, entryLocation, appLocation, false)
	entryTo := normalizeEntryDate(payload.Filters.EntryTo, entryLocation, appLocation, true)

	return map[string]interface{}{
		"search_term":          q,
		"search_tokens":        tokens,
		"status_mode":          nullableString(statusMode),
		"status_value":         nullableString(statusValue),
		"closed_statuses":      payload.ClosedStatuses,
		"priority":             nullableString(priority),
		"lead_type":            nullableString(leadType),
		"owner_mode":           nullableString(ownerMode),
		"owner_id":             ownerID,
		"campaign":             nullableString(campaign),
		"entry_from_datetime":  nullableString(entryFrom),
		"entry_to_datetime":    nullableString(entryTo),
		"follow_up_scope":      nullableString(followUpScope),
		"today":                today,
		"summary_scope":        nullableString(summaryScope),
	}, nil
}

func decodePayload(raw json.RawMessage, target interface{}) error {
	if len(raw) == 0 {
		raw = []byte("{}")
	}

	if err := json.Unmarshal(raw, target); err != nil {
		return &engineError{
			Code:    "invalid_payload_json",
			Message: "Invalid action payload.",
		}
	}

	return nil
}

func writeSuccess(action string, data interface{}) {
	writeResponse(engineResponse{
		Success: true,
		Action:  action,
		Data:    data,
	})
}

func writeFailure(err error) {
	response := engineResponse{
		Success: false,
		Error:   "Protected engine request failed.",
	}

	var engineErr *engineError
	if errors.As(err, &engineErr) {
		response.Error = engineErr.Message
		response.Code = engineErr.Code
		response.Details = engineErr.Details
	}

	writeResponse(response)
}

func writeResponse(response engineResponse) {
	encoder := json.NewEncoder(os.Stdout)
	encoder.SetEscapeHTML(false)
	if err := encoder.Encode(response); err != nil {
		fmt.Fprintf(os.Stdout, "{\"success\":false,\"error\":\"%s\"}\n", "Failed to write protected engine response.")
	}
}

func contains(values []string, candidate string) bool {
	for _, value := range values {
		if strings.TrimSpace(value) == strings.TrimSpace(candidate) {
			return true
		}
	}

	return false
}

func splitTags(tags string) []string {
	parts := strings.Split(tags, ",")
	result := make([]string, 0, len(parts))

	for _, part := range parts {
		tag := strings.TrimSpace(part)
		if tag != "" {
			result = append(result, tag)
		}
	}

	return result
}

func stringValue(value *string) string {
	if value == nil {
		return ""
	}

	return *value
}

func nullableString(value string) interface{} {
	value = strings.TrimSpace(value)
	if value == "" {
		return nil
	}

	return value
}

func parseTimestamp(value string) (time.Time, error) {
	value = strings.TrimSpace(value)
	layouts := []string{
		time.RFC3339,
		"2006-01-02 15:04:05",
		"2006-01-02 15:04",
		"2006-01-02",
	}

	for _, layout := range layouts {
		if parsed, err := time.Parse(layout, value); err == nil {
			return parsed, nil
		}
	}

	return time.Time{}, fmt.Errorf("invalid timestamp")
}

func optionalTimestamp(value *string) (time.Time, bool, error) {
	if value == nil || strings.TrimSpace(*value) == "" {
		return time.Time{}, false, nil
	}

	parsed, err := parseTimestamp(*value)
	if err != nil {
		return time.Time{}, false, err
	}

	return parsed, true, nil
}

func optionalFormattedTimestamp(value *string) (string, bool) {
	if value == nil || strings.TrimSpace(*value) == "" {
		return "", false
	}

	parsed, err := parseTimestamp(*value)
	if err != nil {
		return "", false
	}

	return formatTimestamp(parsed), true
}

func formatTimestamp(value time.Time) string {
	return value.Format("2006-01-02 15:04:05")
}

func buildFollowUpSignature(ownerID *int, followUpAt time.Time) string {
	owner := ""
	if ownerID != nil {
		owner = strconv.Itoa(*ownerID)
	}

	return owner + "|" + followUpAt.Format("2006-01-02 15:04")
}

func uniquePositiveInts(values ...*int) []int {
	seen := map[int]struct{}{}
	result := []int{}

	for _, value := range values {
		if value == nil || *value <= 0 {
			continue
		}
		if _, ok := seen[*value]; ok {
			continue
		}

		seen[*value] = struct{}{}
		result = append(result, *value)
	}

	return result
}

func loadLocation(name string) *time.Location {
	if strings.TrimSpace(name) == "" {
		return time.UTC
	}

	location, err := time.LoadLocation(name)
	if err != nil {
		return time.UTC
	}

	return location
}

func normalizeEntryDate(value string, entryLocation, appLocation *time.Location, endOfDay bool) string {
	value = strings.TrimSpace(value)
	if value == "" {
		return ""
	}

	date, err := time.ParseInLocation("2006-01-02", value, entryLocation)
	if err != nil || date.Format("2006-01-02") != value {
		return ""
	}

	if endOfDay {
		date = date.Add(23*time.Hour + 59*time.Minute + 59*time.Second)
	}

	return date.In(appLocation).Format("2006-01-02 15:04:05")
}
