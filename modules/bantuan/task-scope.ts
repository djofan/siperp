import { hasAnyRole, hasRole, type RoleViewer } from "./permissions";

// Shared by the badge and the destination list: the same task must use the same scope.
export function taskScope(viewer: RoleViewer, task?: "survey" | "distribution" | "proposal_review" | "stage_one_review") {
  if (hasRole(viewer, "admin")) return undefined;
  if (task === "stage_one_review" && hasAnyRole(viewer,["call_center","approver","chair","survey_approver"])) return task;
  if (task === "proposal_review" && !hasRole(viewer,"call_center") && hasAnyRole(viewer,["approver","chair","survey_approver"])) return task;
  if (task === "survey" && hasRole(viewer, "verifier")) return task;
  if (task === "distribution" && hasAnyRole(viewer, ["verifier", "volunteer", "treasurer"])) return task;
  return undefined;
}
