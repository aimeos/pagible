/** @license MIT, https://opensource.org/license/mit */

import gql from "graphql-tag";

export const LIST = gql`
  query CmsCashierEvents($action: String, $term: String, $page: Int) {
    cmsCashierEvents(action: $action, term: $term, first: 50, page: $page) {
      data {
        id
        action
        user_id
        user {
          name
          email
        }
        provider
        source_id
        role
        quantity
        reason
        ends_at
        occurred_at
      }
      paginatorInfo {
        lastPage
        total
      }
    }
  }
`;
