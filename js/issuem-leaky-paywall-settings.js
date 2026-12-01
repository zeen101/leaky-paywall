var $leaky_paywall_settings = jQuery.noConflict();

$leaky_paywall_settings(document).ready(function ($) {
  $("#leaky_paywall_default_restriction_options").on(
    "click",
    "input#add-restriction-row",
    function (event) {
      event.preventDefault();
      var data = {
        action: "issuem-leaky-paywall-add-new-restriction-row",
        nonce: leaky_paywall_js.lpJsNonce,
        "row-key": ++leaky_paywall_restriction_row_key,
      };
      $.post(ajaxurl, data, function (response) {
        $("td#issuem-leaky-paywall-restriction-rows table").append(response);
      });
    }
  );

  // $(".leaky-paywall-subscription-level-row-header").click(function () {
  //   $(this)
  //     .next(".issuem-leaky-paywall-subscription-level-row-table")
  //     .slideToggle("fast", function () {});
  //   // .toggleClass("toggled");
  //   $(this).toggleClass("toggled");
  // });

  $("#collapse-levels").click(function (e) {
    e.preventDefault();
    $(".issuem-leaky-paywall-subscription-level-row-table").each(function () {
      if (!$(this).hasClass("hidden")) {
        $(this).slideUp("fast");
      }
    });

    $(".leaky-paywall-subscription-level-row-header").each(function () {
      if (!$(this).hasClass("hidden")) {
        $(this).addClass("toggled");
      }
    });
  });

  $("#expand-levels").click(function (e) {
    e.preventDefault();
    $(".issuem-leaky-paywall-subscription-level-row-table").each(function () {
      if (!$(this).hasClass("hidden")) {
        $(this).slideDown("fast");
      }
    });

    $(".leaky-paywall-subscription-level-row-header").each(function () {
      if (!$(this).hasClass("hidden")) {
        $(this).removeClass("toggled");
      }
    });
  });

  /**
   * Error notice for a failed settings AJAX request.
   */
  function leakyPaywallAjaxError(xhr) {
    var msg = "Something went wrong loading this. Please try again.";
    if (xhr && xhr.status >= 500) {
      msg =
        "The server returned an error (" +
        xhr.status +
        "). This is often a PHP memory limit, check the PHP error log.";
    }
    return $('<p class="leaky-paywall-ajax-error" style="color: #d63638;"></p>').text(msg);
  }

  /**
   * Swap a row's taxonomy select for the one matching the new post type.
   * Keeps the original select's name so the choice is saved, and puts the
   * original back if the request fails.
   */
  function leakyPaywallReplaceTaxonomySelect(taxCell, post_type) {
    var $old = taxCell.find("select");
    var name = $old.attr("name");

    taxCell.find(".leaky-paywall-ajax-error").remove();
    $old.detach();
    taxCell.append(
      '<div class="spinner" style="visibility: visible; float: left;"></div>'
    );

    $.post(ajaxurl, {
      action: "leaky-paywall-get-restriction-row-post-type-taxonomies",
      nonce: leaky_paywall_js.lpJsNonce,
      post_type: post_type,
    })
      .done(function (response) {
        var $new = $(response);
        if (name) {
          $new.attr("name", name);
        }
        taxCell.find(".spinner").remove();
        taxCell.append($new);
      })
      .fail(function (xhr) {
        taxCell.find(".spinner").remove();
        taxCell.append($old);
        taxCell.append(leakyPaywallAjaxError(xhr));
      });
  }

  // Add new subscription level
  $("#leaky_paywall_subscription_level_options").on(
    "click",
    "input#add-subscription-row",
    function (event) {
      event.preventDefault();
      var $btn = $(this);
      $btn.prop("disabled", true);
      $btn.after('<span class="spinner" style="visibility: visible; float: none; margin: 0 0 0 4px;"></span>');
      var data = {
        action: "issuem-leaky-paywall-add-new-subscription-row",
        nonce: leaky_paywall_js.lpJsNonce,
        "row-key": ++leaky_paywall_subscription_levels_row_key,
      };
      $btn.nextAll(".leaky-paywall-ajax-error").remove();
      $.post(ajaxurl, data, function (response) {
        $btn.hide().next(".spinner").remove();
        $("td#issuem-leaky-paywall-subscription-level-rows").append(
          '<div style="display: none;" class="leaky-paywall-new-level">' +
            response +
            "</div>"
        );
        $("#issuem-leaky-paywall-subscription-level-rows")
          .find(".leaky-paywall-new-level")
          .slideDown("slow");
      }).fail(function (xhr) {
        --leaky_paywall_subscription_levels_row_key;
        $btn.prop("disabled", false).next(".spinner").remove();
        $btn.after(leakyPaywallAjaxError(xhr));
      });
    }
  );

  // Add new access option row within a level
  $("#leaky_paywall_subscription_level_options").on(
    "click",
    "input#add-subscription-row-post-type",
    function (event) {
      event.preventDefault();
      var row_key = $(this).data("row-key");
      var select_post_key =
        "leaky_paywall_subscription_row_" + row_key + "_last_post_type_key";
      var data = {
        action: "issuem-leaky-paywall-add-new-subscription-row-post-type",
        nonce: leaky_paywall_js.lpJsNonce,
        "select-post-key": ++window[select_post_key],
        "row-key": row_key,
      };
      $.post(ajaxurl, data, function (response) {
        $(
          "#issuem-leaky-paywall-subsciption-row-" +
            row_key +
            "-post-types table"
        ).append(response);
      });
    }
  );

  $("#issuem-leaky-paywall-subscription-level-rows").on(
    "change",
    "select.subscription_length_type",
    function (event) {
      var parent = $(this).parent();
      if ("unlimited" == $(this).val()) {
        $(".interval_count", parent).data(
          "prev-value",
          $(".interval_count", parent).val()
        );
        $(".interval_div", parent).hide();
        $(".interval_count", parent).val("-1");
      } else {
        $(".interval_count", parent).val(
          $(".interval_count", parent).data("prev-value")
        );
        $(".interval_div", parent).show();
      }
    }
  );

  $("#issuem-leaky-paywall-subscription-level-rows").on(
    "change",
    ".issuem-leaky-paywall-row-post-type select.allowed_type",
    function (event) {
      var parent = $(this).parent();
      if ("unlimited" == $(this).val()) {
        $(".allowed_value", parent).data(
          "prev-value",
          $(".allowed_value", parent).val()
        );
        $(".allowed_value_div", parent).hide();
        $(".allowed_value", parent).val("0");
      } else {
        $(".allowed_value", parent).val(
          $(".allowed_value", parent).data("prev-value")
        );
        $(".allowed_value_div", parent).show();
      }
    }
  );

  $("#leaky_paywall_default_restriction_options").on(
    "click",
    ".delete-restriction-row",
    function (event) {
      event.preventDefault();
      var parent = $(this).parents(".issuem-leaky-paywall-restriction-row");
      parent.slideUp("normal", function () {
        $(this).remove();
      });
    }
  );

  $("#issuem-leaky-paywall-subscription-level-rows").on(
    "click",
    ".delete-subscription-level",
    function (event) {
      event.preventDefault();

      if (window.confirm("Are you sure you want to delete this level?")) {
        var parent = $(this).parents(
          ".issuem-leaky-paywall-subscription-level-row-table"
        );
        parent.slideUp("normal", function () {
          $(this).hide();
          $(".deleted-subscription", this).val(1);
        });
        parent.prev(".leaky-paywall-subscription-level-row-header").hide();
      }

    }
  );

  $("#issuem-leaky-paywall-subscription-level-rows").on(
    "click",
    ".delete-post-type-row",
    function (event) {
      event.preventDefault();
      var parent = $(this)
        .parent()
        .parent(".issuem-leaky-paywall-row-post-type");
      parent.slideUp("normal", function () {
        $(this).remove();
      });
    }
  );

  $('.leaky-paywall-level-delete').click(function(e) {

    let levelId = $(this).data('level-id');

    if (window.confirm("Are you sure you want to delete this level?")) {

    } else {
      e.preventDefault();
    }

  });

  $("#issuem-leaky-paywall-restriction-rows").on(
    "change",
    ".leaky-paywall-restriction-post-type",
    function () {
      // replace taxonomy select with loader
      var post_type = $(this).children("option:selected").val();
      var taxCell = $(this).parent().next();
      leakyPaywallReplaceTaxonomySelect(taxCell, post_type);
    }
  );

  $(".issuem-leaky-paywall-subscription-level-row-table").on(
    "change",
    ".select_level_post_type",
    function () {
      // replace taxonomy select with loader
      var post_type = $(this).children("option:selected").val();
      var taxCell = $(this).parent().next();
      leakyPaywallReplaceTaxonomySelect(taxCell, post_type);
    }
  );

  $("#enable_combined_restrictions").click(function () {
    if ($(this).is(":checked")) {
      $(".restriction-allowed-number-setting").css("display", "none");
      $(".allowed-number-helper-text").css("display", "block");
      $(".combined-restrictions-total-allowed").removeClass("hide-setting");
    } else {
      $(".restriction-allowed-number-setting").css("display", "block");
      $(".allowed-number-helper-text").css("display", "none");
      $(".combined-restrictions-total-allowed").addClass("hide-setting");
    }
  });

  $('input[name="restriction_method"]').on("change", function () {
    if ("server" !== $(this).val()) {
      $(".restriction-options-post-container").removeClass("hide-setting");
      $(".restriction-options-page-container").removeClass("hide-setting");
    } else {
      $(".restriction-options-post-container").addClass("hide-setting");
      $(".restriction-options-page-container").addClass("hide-setting");
    }
  });

  $("#enable_account_upgrade_prompt").on("change", function () {
    $(".account-upgrade-prompt-fields").toggleClass("hide-setting", !$(this).is(":checked"));
  });

  // Toggle email enabled/disabled from list table
  $(".lp-toggle-email").on("click", function () {
    var $btn = $(this);
    var $icon = $btn.find(".dashicons");
    $btn.prop("disabled", true).css("opacity", 0.5);

    $.post(ajaxurl, {
      action: "lp_toggle_email",
      nonce: leaky_paywall_js.lpJsNonce,
      email_id: $btn.data("email-id"),
    }, function (response) {
      if (response.success) {
        var enabled = response.data.enabled === "yes";
        $icon
          .removeClass("dashicons-yes-alt dashicons-marker")
          .addClass(enabled ? "dashicons-yes-alt" : "dashicons-marker")
          .css("color", enabled ? "#00a32a" : "#ccc");
        $btn.attr("title", enabled ? "Enabled — click to disable" : "Disabled — click to enable");
      }
    }).always(function () {
      $btn.prop("disabled", false).css("opacity", 1);
    });
  });

  $(".stripe-recurring").click(function (e) {
    if ($(this).is(":checked")) {
      $(this).siblings("span").removeClass("hidden");
    } else {
      $(this).siblings("span").addClass("hidden");
    }
  });
});
