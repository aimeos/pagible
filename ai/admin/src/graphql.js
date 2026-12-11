/** @license MIT, https://opensource.org/license/mit */

import gql from "graphql-tag";

const FIELDS = gql`
  fragment CmsAgentFields on CmsAgent {
    id
    status
    name
    prompt
    schedule
    events
    next_run_at
    last_run_at
    last_status
    editor
    busy
  }
`;

export const LIST = gql`
  query CmsAgents {
    cmsAgents {
      ...CmsAgentFields
    }
    cmsAgentServer {
      enabled
      actions
      events
      editor
    }
  }
  ${FIELDS}
`;

export const RUNS = gql`
  query CmsAgentRuns($agent: ID!, $limit: Int) {
    cmsAgentRuns(agent: $agent, limit: $limit) {
      id
      status
      trigger
      items
      skipped
      changes
      output
      steps
      error
      usage
      restricted
      created_at
      finished_at
    }
  }
`;

export const ADD = gql`
  mutation AddAgent($input: CmsAgentInput!) {
    addAgent(input: $input) {
      ...CmsAgentFields
    }
  }
  ${FIELDS}
`;

export const SAVE = gql`
  mutation SaveAgent($id: ID!, $input: CmsAgentInput!) {
    saveAgent(id: $id, input: $input) {
      ...CmsAgentFields
    }
  }
  ${FIELDS}
`;

export const RUN = gql`
  mutation RunAgent($id: ID!) {
    runAgent(id: $id) {
      id
      status
      error
      created_at
    }
  }
`;

export const DROP = gql`
  mutation DropAgent($id: [ID!]!) {
    dropAgent(id: $id)
  }
`;
